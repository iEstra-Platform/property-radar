<?php

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Domain\FeatureEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FreeEntitlements implements FeatureEntitlements
{
    private function period(string $period): string
    {
        return match ($period) {
            'day' => now('UTC')->format('Y-m-d'), 'month' => now('UTC')->format('Y-m'), default => 'lifetime'
        };
    }

    /** @return list<array<string,mixed>> */
    public function forUser(User $user): array
    {
        $features = DB::table('feature_entitlements')->orderBy('key')->limit(100)->get();
        $usage = DB::table('feature_usage')->where('user_id', $user->id)->whereIn('period_key', ['lifetime', now('UTC')->format('Y-m-d'), now('UTC')->format('Y-m')])->get(['feature_entitlement_id', 'period_key', 'used'])->keyBy(fn ($row) => $row->feature_entitlement_id.':'.$row->period_key);

        return $features->map(function ($feature) use ($usage) {
            $used = (int) ($usage->get($feature->id.':'.$this->period($feature->period))->used ?? 0);

            return ['key' => $feature->key, 'type' => $feature->type, 'value' => $feature->type === 'boolean' ? (bool) $feature->free_value : $feature->free_value, 'period' => $feature->period, 'used' => $used, 'remaining' => $feature->type === 'limit' ? max(0, $feature->free_value - $used) : null];
        })->all();
    }

    public function allows(User $user, string $key): bool
    {
        $feature = collect($this->forUser($user))->firstWhere('key', $key);

        return $feature !== null && ($feature['type'] === 'boolean' ? $feature['value'] === true : ($feature['type'] === 'limit' && $feature['remaining'] > 0));
    }

    public function ensureWithin(User $user, string $key, int $quantity): void
    {
        $feature = DB::table('feature_entitlements')->where('key', $key)->first();
        if (! $feature || $feature->type !== 'limit' || $quantity < 0 || $quantity > $feature->free_value) {
            throw ValidationException::withMessages(['entitlement' => ['The available feature limit would be exceeded.']]);
        }
    }

    public function minimumInterval(User $user, string $key): int
    {
        $feature = DB::table('feature_entitlements')->where('key', $key)->where('type', 'frequency')->first();
        abort_unless($feature !== null, 403);

        return (int) $feature->free_value;
    }

    public function consume(User $user, string $key, int $quantity = 1): void
    {
        abort_unless($quantity > 0, 422);
        DB::transaction(function () use ($user, $key, $quantity) {
            $feature = DB::table('feature_entitlements')->where('key', $key)->where('type', 'limit')->first();
            abort_unless($feature !== null, 403);
            $period = $this->period($feature->period);
            DB::table('feature_usage')->insertOrIgnore(['user_id' => $user->id, 'feature_entitlement_id' => $feature->id, 'period_key' => $period, 'used' => 0]);
            $query = DB::table('feature_usage')->where('user_id', $user->id)->where('feature_entitlement_id', $feature->id)->where('period_key', $period);
            $usage = $query->lockForUpdate()->firstOrFail();
            $this->ensureWithin($user, $key, $usage->used + $quantity);
            $query->increment('used', $quantity);
        });
    }
}
