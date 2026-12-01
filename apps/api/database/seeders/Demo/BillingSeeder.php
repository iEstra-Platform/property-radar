<?php

namespace Database\Seeders\Demo;

use App\Modules\Demo\Application\DemoGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Free, individually owned local fixture subscriptions; no payments are implied. */
final class BillingSeeder
{
    public function __construct(private DemoGuard $guard) {}

    public function create(string $batch): int
    {
        $this->guard->assertSafe();

        return DB::transaction(fn () => $this->createWithinTransaction($batch));
    }

    private function createWithinTransaction(string $batch): int
    {
        $fixture = DB::table('demo_seed_batches')->where('id', $batch)->where('status', 'completed')->lockForUpdate()->first();
        if (! $fixture) {
            throw new RuntimeException('A completed demo batch is required.');
        }
        $existing = DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'billing_subscriptions')->count();
        if ($existing > 0) {
            return $existing;
        }
        $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('p.code', 'free')->where('p.status', 'active')->where('v.interval', 'month')->where('v.amount_minor', 0)->whereNull('v.retired_at')->first(['v.id']);
        if (! $version) {
            throw new RuntimeException('A configured active zero-cost monthly plan is required.');
        }
        $users = DB::table('users')->where('status', 'active')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', 'users')->whereNull('removed_at')->select('record_id'))->orderBy('email')->limit($fixture->profile === 'small' ? 10 : 60)->get(['id']);
        if ($users->isEmpty()) {
            throw new RuntimeException('No registered active demo accounts are available.');
        }
        if (DB::table('billing_accounts')->whereIn('owner_user_id', $users->pluck('id'))->exists()) {
            throw new RuntimeException('A selected demo account already has billing data; no records were changed.');
        }
        $start = CarbonImmutable::parse($fixture->reference_date, 'UTC')->startOfDay();
        foreach ($users as $user) {
            $account = $this->insert($batch, 'billing_accounts', ['owner_user_id' => $user->id, 'kind' => 'personal', 'currency' => 'PHP', 'name' => 'Demo account']);
            $subscription = $this->insert($batch, 'billing_subscriptions', ['billing_account_id' => $account, 'plan_version_id' => $version->id, 'status' => 'active', 'period_start' => $start, 'period_end' => $start->addMonth(), 'renewal_at' => null, 'provider' => null]);
            DB::table('billing_subscription_history')->insert(['subscription_id' => $subscription, 'to_status' => 'active', 'reason' => 'Fictional local zero-cost subscription fixture; no payment.', 'created_at' => $start]);
        }

        return $users->count();
    }

    /** @param array<string,mixed> $values */
    private function insert(string $batch, string $table, array $values): int
    {
        $id = (int) DB::table($table)->insertGetId($values);
        DB::table('demo_seed_records')->insert(['batch_id' => $batch, 'resource' => $table, 'record_id' => DB::table($table)->where('id', $id)->value('public_id'), 'created_by_batch' => true]);

        return $id;
    }
}
