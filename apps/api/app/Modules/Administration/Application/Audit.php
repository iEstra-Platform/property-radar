<?php

namespace App\Modules\Administration\Application;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Audit implements SecurityAudit
{
    private const SAFE = ['title', 'asking_price_minor', 'transaction_type', 'name', 'email', 'status', 'email_verified_at', 'role_ids', 'permissions', 'owner_id', 'member_id', 'verification_status', 'type', 'active', 'session_id', 'organization_id', 'categories', 'alert_interval_minutes', 'key', 'category', 'psgc_code', 'level', 'saved', 'slug', 'official_website', 'is_published', 'claimed_tower_count', 'verified_tower_count', 'claimed_unit_count', 'verified_unit_count', 'price_minor', 'total_contract_price_minor', 'monthly_equity_minor', 'equity_period_months', 'target_turnover_at', 'actual_turnover_at', 'progress_percent', 'valid_from', 'valid_until', 'update_date', 'document_type', 'claim_type', 'adapter_type', 'access_method', 'reuse_permission_status', 'permission_reviewed_at', 'enabled', 'health_status', 'collection_frequency_minutes', 'rate_limit_requests', 'rate_limit_window_seconds', 'max_requests', 'max_tokens', 'max_estimated_cost_minor', 'provider', 'model', 'report_key'];

    /** @param array<string,mixed> $before
     * @param array<string,mixed> $after */
    public function record(?User $actor, string $action, string $type, string $target, array $before = [], array $after = [], ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['public_id' => strtolower((string) Str::ulid()), 'actor_id' => $actor?->id, 'action' => $action, 'target_type' => $type, 'target_id' => $target, 'occurred_at' => now(), 'request_id' => request()->attributes->get('request_id'), 'previous_values' => json_encode((object) array_intersect_key($before, array_flip(self::SAFE)), JSON_THROW_ON_ERROR), 'new_values' => json_encode((object) array_intersect_key($after, array_flip(self::SAFE)), JSON_THROW_ON_ERROR), 'reason' => $reason, 'context' => json_encode(['channel' => app()->runningInConsole() ? 'console' : 'http'], JSON_THROW_ON_ERROR)]);
    }
}
