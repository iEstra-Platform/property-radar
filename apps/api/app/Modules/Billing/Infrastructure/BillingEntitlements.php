<?php

namespace App\Modules\Billing\Infrastructure;

use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Identity\Infrastructure\FreeEntitlements;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BillingEntitlements implements FeatureEntitlements
{
    public function __construct(private FreeEntitlements $free) {}

    /** @return list<array<string,mixed>> */
    public function forUser(User $user): array
    {
        $base = $this->free->forUser($user);
        $account = $this->account($user, false);
        if (! $account) {
            return $base;
        }
        $version = DB::table('billing_subscriptions as s')->join('billing_plan_versions as v', 'v.id', '=', 's.plan_version_id')->where('s.billing_account_id', $account)->whereIn('s.status', ['trialing', 'active', 'past_due', 'scheduled_cancellation'])->where(fn ($q) => $q->whereNull('s.period_end')->orWhere('s.period_end', '>', now())->orWhere(fn ($past) => $past->where('s.status', 'past_due')->where('s.grace_ends_at', '>', now())))->orderByDesc('s.updated_at')->first(['v.features']);
        $version ??= DB::table('billing_entitlement_grants as g')->join('billing_plan_versions as v', 'v.id', '=', 'g.plan_version_id')->where('g.account_id', $account)->whereNull('g.revoked_at')->where('g.starts_at', '<=', now())->where(fn ($q) => $q->whereNull('g.ends_at')->orWhere('g.ends_at', '>', now()))->orderByDesc('g.starts_at')->first(['v.features']);
        if (! $version) {
            return $base;
        }
        $features = json_decode($version->features, true) ?: [];
        $periodKeys = ['lifetime', now('UTC')->format('Y-m-d'), now('UTC')->format('Y-m')];
        $usage = DB::table('billing_usage as u')->join('billing_features as f', 'f.id', '=', 'u.feature_id')->where('u.billing_account_id', $account)->whereIn('u.period_key', $periodKeys)->get(['f.key', 'u.used', 'u.period_key'])->keyBy(fn ($row) => $row->key.':'.$row->period_key);
        foreach ($base as &$item) {
            if (array_key_exists($item['key'], $features)) {
                $item['value'] = $features[$item['key']];
                if ($item['type'] === 'limit') {
                    $period = match ($item['period']) {
                        'day' => now('UTC')->format('Y-m-d'), 'month' => now('UTC')->format('Y-m'), default => 'lifetime'
                    };
                    $item['used'] = (int) ($usage->get($item['key'].':'.$period)->used ?? 0);
                    $item['remaining'] = max(0, (int) $item['value'] - $item['used']);
                }
            }
        }
        unset($item);

        return $base;
    }

    public function allows(User $user, string $key): bool
    {
        $feature = collect($this->forUser($user))->firstWhere('key', $key);

        return $feature !== null && ($feature['type'] === 'boolean' ? $feature['value'] === true : ($feature['type'] === 'limit' && $feature['remaining'] > 0));
    }

    public function ensureWithin(User $user, string $key, int $quantity): void
    {
        $feature = collect($this->forUser($user))->firstWhere('key', $key);
        if (! $feature || $feature['type'] !== 'limit' || $quantity < 0 || $quantity > (int) $feature['value']) {
            throw ValidationException::withMessages(['entitlement' => ['The available feature limit would be exceeded.']]);
        }
    }

    public function consume(User $user, string $key, int $quantity = 1): void
    {
        abort_unless($quantity > 0, 422);
        $feature = collect($this->forUser($user))->firstWhere('key', $key);
        abort_unless($feature !== null && $feature['type'] === 'limit', 403);
        $accountId = $this->account($user, false);
        $hasPaidEntitlement = $accountId && (DB::table('billing_subscriptions')->where('billing_account_id', $accountId)->whereIn('status', ['trialing', 'active', 'past_due', 'scheduled_cancellation'])->where(fn ($q) => $q->whereNull('period_end')->orWhere('period_end', '>', now())->orWhere(fn ($past) => $past->where('status', 'past_due')->where('grace_ends_at', '>', now())))->exists()
            || DB::table('billing_entitlement_grants')->where('account_id', $accountId)->whereNull('revoked_at')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists());
        if (! $hasPaidEntitlement || ! DB::table('billing_features')->where('key', $key)->exists()) {
            $this->free->consume($user, $key, $quantity);

            return;
        }
        if ($feature['remaining'] !== null && $quantity > (int) $feature['remaining']) {
            throw ValidationException::withMessages(['entitlement' => ['The available feature limit would be exceeded.']]);
        }
        DB::transaction(function () use ($user, $key, $quantity, $feature) {
            $accountId = $this->account($user, true);
            $featureId = DB::table('billing_features')->where('key', $key)->value('id');
            abort_unless($featureId, 403);
            $period = match ($feature['period']) {
                'day' => now('UTC')->format('Y-m-d'), 'month' => now('UTC')->format('Y-m'), default => 'lifetime'
            };
            DB::table('billing_usage')->insertOrIgnore(['billing_account_id' => $accountId, 'feature_id' => $featureId, 'period_key' => $period, 'used' => 0, 'updated_at' => now()]);
            $row = DB::table('billing_usage')->where('billing_account_id', $accountId)->where('feature_id', $featureId)->where('period_key', $period)->lockForUpdate()->first();
            if ($feature['remaining'] !== null && (int) $row->used + $quantity > (int) $feature['value']) {
                throw ValidationException::withMessages(['entitlement' => ['The available feature limit would be exceeded.']]);
            }
            DB::table('billing_usage')->where('id', $row->id)->increment('used', $quantity, ['updated_at' => now()]);
        });
    }

    public function minimumInterval(User $user, string $key): int
    {
        $feature = collect($this->forUser($user))->firstWhere('key', $key);
        abort_unless($feature !== null && $feature['type'] === 'frequency', 403);

        return (int) $feature['value'];
    }

    private function account(User $user, bool $create): ?int
    {
        $account = DB::table('billing_accounts')->where('owner_user_id', $user->id)->value('id');
        if ($account || ! $create) {
            return $account ? (int) $account : null;
        }

        DB::table('billing_accounts')->insertOrIgnore(['owner_user_id' => $user->id, 'kind' => 'personal', 'currency' => 'PHP', 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('billing_accounts')->where('owner_user_id', $user->id)->value('id');
    }
}
