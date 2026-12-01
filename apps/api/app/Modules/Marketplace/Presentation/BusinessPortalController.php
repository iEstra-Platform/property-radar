<?php

namespace App\Modules\Marketplace\Presentation;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class BusinessPortalController
{
    public function __construct(private SecurityAudit $audit) {}

    public function profile(Request $request): JsonResponse
    {
        $profile = DB::table('organization_business_profiles')->where('owner_user_id', $request->user()->id)->first();

        return ApiResponse::success(['profile' => $profile ? $this->publicProfile($profile) : null]);
    }

    public function saveProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:180'], 'slug' => ['required', 'string', 'max:220', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'business_type' => ['required', Rule::in(['brokerage', 'developer', 'service-provider'])],
            'description' => ['nullable', 'string', 'max:6000'], 'website_url' => ['nullable', 'url:https', 'max:2000'],
            'service_areas' => ['sometimes', 'array', 'max:40'], 'service_areas.*' => ['string', 'max:120'],
            'categories' => ['sometimes', 'array', 'max:20'], 'categories.*' => ['string', 'max:80'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $status = DB::transaction(function () use ($request, $data): string {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('organization_business_profiles')->where('owner_user_id', $request->user()->id)->lockForUpdate()->first();
            abort_if(DB::table('organization_business_profiles')->where('slug', $data['slug'])->when($existing, fn ($q) => $q->where('id', '<>', $existing->id))->exists(), 422, 'This public profile URL is already in use.');
            $now = now();
            $payload = [
                'display_name' => $data['display_name'], 'slug' => $data['slug'], 'description' => $data['description'] ?? null,
                'website_url' => $data['website_url'] ?? null, 'service_areas' => json_encode($data['service_areas'] ?? []),
                'categories' => json_encode($data['categories'] ?? []), 'business_type' => $data['business_type'], 'status' => 'pending_review', 'updated_at' => $now,
            ];
            if ($existing) {
                DB::table('organization_business_profiles')->where('id', $existing->id)->update($payload);
            } else {
                DB::table('organization_business_profiles')->insert($payload + ['owner_user_id' => $request->user()->id, 'created_at' => $now]);
            }
            $this->audit->record($request->user(), 'marketplace.business_profile_updated', 'user', $request->user()->public_id, [], ['profile_status' => $payload['status']], $data['reason']);

            return $payload['status'];
        });

        return ApiResponse::success(['message' => 'Business profile saved for review.', 'status' => $status], 200);
    }

    public function listings(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'status' => ['sometimes', Rule::in(['draft', 'pending_verification', 'published', 'unavailable', 'expired', 'archived', 'rejected'])]]);
        $query = DB::table('property_listings as l')->join('properties as p', 'p.id', '=', 'l.property_id')->where('l.contact_user_id', $request->user()->id);
        if (isset($data['status'])) {
            $query->where('l.status', $data['status']);
        }

        return ApiResponse::page($query->orderByDesc('l.id')->paginate($data['per_page'] ?? 25, ['l.public_id as id', 'l.title', 'l.status', 'l.transaction_type', 'l.asking_price_minor', 'l.last_checked_at', 'p.slug', 'l.created_at']));
    }

    public function inquiries(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'status' => ['sometimes', Rule::in(['new', 'in_progress', 'responded', 'closed', 'spam'])]]);
        $query = DB::table('property_inquiries as i')->join('property_listings as l', 'l.id', '=', 'i.listing_id')->where('i.recipient_user_id', $request->user()->id);
        if (isset($data['status'])) {
            $query->where('i.status', $data['status']);
        }

        return ApiResponse::page($query->orderByDesc('i.created_at')->orderByDesc('i.id')->paginate($data['per_page'] ?? 25, ['i.public_id as id', 'i.status', 'i.created_at', 'l.public_id as listing_id', 'l.title as listing_title']));
    }

    public function inquiry(Request $request, string $inquiry): JsonResponse
    {
        $row = DB::table('property_inquiries as i')->join('users as u', 'u.id', '=', 'i.buyer_id')->join('property_listings as l', 'l.id', '=', 'i.listing_id')->where('i.recipient_user_id', $request->user()->id)->where('i.public_id', $inquiry)->first(['i.public_id as id', 'i.message', 'i.consent_text', 'i.consent_version', 'i.consented_at', 'i.status', 'i.created_at', 'u.name as buyer_name', 'u.email as buyer_email', 'l.public_id as listing_id', 'l.title as listing_title']);
        abort_if($row === null, 404);
        $row->message = Crypt::decryptString($row->message);

        return ApiResponse::success($row);
    }

    public function updateInquiry(Request $request, string $inquiry): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['in_progress', 'responded', 'closed', 'spam'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $inquiry, $data): void {
            $row = DB::table('property_inquiries')->where('recipient_user_id', $request->user()->id)->where('public_id', $inquiry)->lockForUpdate()->first();
            abort_if($row === null, 404);
            DB::table('property_inquiries')->where('id', $row->id)->update(['status' => $data['status'], 'updated_at' => now()]);
            $this->audit->record($request->user(), 'marketplace.inquiry_status_changed', 'property_inquiry', $row->public_id, ['status' => $row->status], ['status' => $data['status']], $data['reason']);
        });

        return ApiResponse::success(['message' => 'Inquiry updated.']);
    }

    /** @return array<string,mixed> */
    private function publicProfile(object $profile): array
    {
        return ['id' => $profile->public_id, 'display_name' => $profile->display_name, 'slug' => $profile->slug, 'business_type' => $profile->business_type, 'description' => $profile->description, 'website_url' => $profile->website_url, 'service_areas' => json_decode($profile->service_areas, true) ?: [], 'categories' => json_decode($profile->categories, true) ?: [], 'status' => $profile->status];
    }
}
