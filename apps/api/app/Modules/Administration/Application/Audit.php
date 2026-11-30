<?php

namespace App\Modules\Administration\Application;

use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Audit implements SecurityAudit
{
    private const SAFE = ['title', 'asking_price_minor', 'transaction_type', 'name', 'email', 'status', 'email_verified_at', 'role_ids', 'permissions', 'owner_id', 'member_id', 'verification_status', 'type', 'active', 'session_id', 'organization_id', 'categories', 'alert_interval_minutes', 'key', 'category', 'psgc_code', 'level', 'saved'];

    /** @param array<string,mixed> $before
     * @param array<string,mixed> $after */
    public function record(?User $actor, string $action, string $type, string $target, array $before = [], array $after = [], ?string $reason = null): void
    {
        DB::table('audit_events')->insert(['public_id' => strtolower((string) Str::ulid()), 'actor_id' => $actor?->id, 'action' => $action, 'target_type' => $type, 'target_id' => $target, 'occurred_at' => now(), 'request_id' => request()->attributes->get('request_id'), 'previous_values' => json_encode((object) array_intersect_key($before, array_flip(self::SAFE)), JSON_THROW_ON_ERROR), 'new_values' => json_encode((object) array_intersect_key($after, array_flip(self::SAFE)), JSON_THROW_ON_ERROR), 'reason' => $reason, 'context' => json_encode(['channel' => app()->runningInConsole() ? 'console' : 'http'], JSON_THROW_ON_ERROR)]);
    }
}
