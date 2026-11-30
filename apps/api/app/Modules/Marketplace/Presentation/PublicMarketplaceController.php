<?php

namespace App\Modules\Marketplace\Presentation;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Marketplace\Infrastructure\PropertyInquiryReceived;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

final class PublicMarketplaceController
{
    private const CONSENT_VERSION = '2026-12-01';

    private const INQUIRY_CONSENT = 'I agree that PropertyRadar PH may share my account name, email address, and inquiry with the organization responsible for this listing so it can respond.';

    public function __construct(private SecurityAudit $audit) {}

    public function inquire(Request $request, string $listing): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            'consent' => ['required', 'accepted'],
        ]);
        $inquiry = DB::transaction(function () use ($request, $listing, $data) {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            $target = DB::table('property_listings as l')->join('organizations as o', 'o.id', '=', 'l.organization_id')->where('l.public_id', $listing)->where('l.status', 'published')->where('o.status', 'active')->lockForUpdate()->first(['l.id', 'l.public_id', 'l.title', 'o.id as organization_id', 'o.public_id as organization_public_id', 'o.owner_id']);
            abort_if($target === null, 404);
            $recent = DB::table('property_inquiries')->where('listing_id', $target->id)->where('buyer_id', $request->user()->id)->where('created_at', '>', now()->subHours(24))->exists();
            abort_if($recent, 429, 'You have already sent an inquiry for this listing recently.');
            $id = DB::table('property_inquiries')->insertGetId([
                'listing_id' => $target->id, 'recipient_organization_id' => $target->organization_id, 'buyer_id' => $request->user()->id,
                'message' => Crypt::encryptString(trim($data['message'])), 'consent_text' => self::INQUIRY_CONSENT, 'consent_version' => self::CONSENT_VERSION,
                'consented_at' => now(), 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $created = DB::table('property_inquiries')->where('id', $id)->first(['public_id']);
            $this->audit->record($request->user(), 'marketplace.property_inquiry_created', 'property_inquiry', $created->public_id, [], ['listing_id' => $listing, 'recipient_organization_id' => $target->organization_public_id, 'consent_version' => self::CONSENT_VERSION]);
            $recipient = DB::table('users')->where('id', $target->owner_id)->first(['email']);

            return ['id' => $created->public_id, 'target' => $target, 'email' => $recipient?->email];
        });
        if ($inquiry['email']) {
            Notification::route('mail', $inquiry['email'])->notify(new PropertyInquiryReceived((string) $inquiry['target']->title, $inquiry['target']->organization_public_id));
        }

        return ApiResponse::success(['message' => 'Your inquiry was sent to the listing organization.', 'id' => $inquiry['id']], 201);
    }

    public function providers(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'string', 'max:80'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'], 'cursor' => ['nullable', 'string', 'max:2048']]);
        $query = DB::table('organization_business_profiles as p')->join('organizations as o', 'o.id', '=', 'p.organization_id')->where('p.status', 'published')->where('o.status', 'active')->where('o.verification_status', 'verified')->where('o.type', 'service-provider');
        if (! empty($data['q'])) {
            $query->where('p.display_name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if (! empty($data['category'])) {
            $query->whereJsonContains('p.categories', $data['category']);
        }
        $page = $query->orderBy('p.slug')->orderBy('p.id')->cursorPaginate($data['per_page'] ?? 24, ['p.public_id as id', 'p.display_name', 'p.slug', 'p.description', 'p.website_url', 'p.service_areas', 'p.categories', 'p.id as cursor_id']);

        return ApiResponse::page($page, static function ($row) {
            $row->service_areas = json_decode($row->service_areas, true) ?: [];
            $row->categories = json_decode($row->categories, true) ?: [];
            unset($row->cursor_id);

            return $row;
        });
    }

    public function adminProfiles(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'per_page' => ['sometimes', 'integer', Rule::in([25, 50, 100])], 'status' => ['sometimes', Rule::in(['draft', 'pending_review', 'published', 'rejected'])], 'q' => ['nullable', 'string', 'max:120'], 'sort' => ['sometimes', Rule::in(['display_name', 'slug', 'status', 'organization', 'type', 'verification_status', 'updated_at'])], 'direction' => ['sometimes', Rule::in(['asc', 'desc'])]]);
        $sorts = ['display_name' => 'p.display_name', 'slug' => 'p.slug', 'status' => 'p.status', 'organization' => 'o.name', 'type' => 'o.type', 'verification_status' => 'o.verification_status', 'updated_at' => 'p.updated_at'];
        $query = DB::table('organization_business_profiles as p')->join('organizations as o', 'o.id', '=', 'p.organization_id')->select(['p.public_id as id', 'p.display_name', 'p.slug', 'p.status', 'o.name as organization', 'o.type', 'o.verification_status', 'p.updated_at']);
        if (isset($data['status'])) {
            $query->where('p.status', $data['status']);
        }
        if (! empty($data['q'])) {
            $query->where(fn ($q) => $q->where('p.display_name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%')->orWhere('o.name', 'ilike', '%'.addcslashes($data['q'], '%_\\').'%'));
        }

        return ApiResponse::page($query->orderBy($sorts[$data['sort'] ?? 'updated_at'], $data['direction'] ?? 'desc')->orderByDesc('p.id')->paginate($data['per_page'] ?? 25));
    }

    public function reviewProfile(Request $request, string $profile): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['published', 'rejected'])], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $profile, $data): void {
            $row = DB::table('organization_business_profiles')->where('public_id', $profile)->lockForUpdate()->first();
            abort_if($row === null, 404);
            DB::table('organization_business_profiles')->where('id', $row->id)->update(['status' => $data['status'], 'updated_at' => now()]);
            $this->audit->record($request->user(), 'marketplace.business_profile_reviewed', 'business_profile', $row->public_id, ['status' => $row->status], ['status' => $data['status']], $data['reason']);
        });

        return ApiResponse::success(['message' => 'Business profile review recorded.']);
    }
}
