<?php

namespace App\Modules\Marketplace\Presentation;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class MarketingConsentController
{
    private const CATEGORIES = ['property_newsletter', 'new_projects', 'price_changes', 'market_reports'];

    public function __construct(private SecurityAudit $audit) {}

    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('marketing_consents')->where('user_id', $request->user()->id)->get(['category', 'consented_at', 'withdrawn_at']);
        $states = [];
        foreach (self::CATEGORIES as $category) {
            $states[$category] = ['subscribed' => false, 'consented_at' => null];
        }
        foreach ($rows as $row) {
            $states[$row->category] = ['subscribed' => $row->withdrawn_at === null, 'consented_at' => $row->consented_at];
        }

        return ApiResponse::success($states);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'consents' => ['required', 'array', 'size:'.count(self::CATEGORIES)],
            'consents.property_newsletter' => ['required', 'boolean'], 'consents.new_projects' => ['required', 'boolean'],
            'consents.price_changes' => ['required', 'boolean'], 'consents.market_reports' => ['required', 'boolean'],
            'policy_version' => ['required', 'string', Rule::in(['2026-12-01'])],
        ]);
        DB::transaction(function () use ($request, $data): void {
            foreach (self::CATEGORIES as $category) {
                $enabled = (bool) $data['consents'][$category];
                $old = DB::table('marketing_consents')->where('user_id', $request->user()->id)->where('category', $category)->lockForUpdate()->first();
                if (! $enabled && ! $old) {
                    continue;
                }
                $createdAt = $old ? $old->created_at : now();
                $payload = $enabled
                    ? ['consented_at' => $old && $old->withdrawn_at === null ? $old->consented_at : now(), 'withdrawn_at' => null, 'source' => 'account_preferences']
                    : ['consented_at' => $old->consented_at, 'withdrawn_at' => $old->withdrawn_at === null ? now() : $old->withdrawn_at, 'source' => 'account_preferences'];
                DB::table('marketing_consents')->updateOrInsert(['user_id' => $request->user()->id, 'category' => $category], $payload + ['policy_version' => $data['policy_version'], 'updated_at' => now(), 'created_at' => $createdAt]);
            }
            $this->audit->record($request->user(), 'marketing.consent_preferences_updated', 'user', $request->user()->public_id, [], ['categories' => array_keys(array_filter($data['consents']))]);
        });

        return ApiResponse::success(['message' => 'Marketing preferences saved.']);
    }
}
