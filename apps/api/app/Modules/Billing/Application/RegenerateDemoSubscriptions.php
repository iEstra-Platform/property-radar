<?php

namespace App\Modules\Billing\Application;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Application\PrivilegedAccess;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Restore free demo access on retained accounts after an explicit retirement. */
final class RegenerateDemoSubscriptions
{
    public function __construct(private DemoGuard $guard, private SecurityAudit $audit) {}

    /** @return array{created:int,skipped:int} */
    public function run(User $actor): array
    {
        $this->guard->assertSafe();
        PrivilegedAccess::authorize($actor, 'billing.grants.manage');

        return DB::transaction(function () use ($actor) {
            if (! DB::selectOne('SELECT pg_try_advisory_xact_lock(73120) AS locked')->locked) {
                throw new RuntimeException('Another demo operation is running.');
            }
            $batch = DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->lockForUpdate()->first();
            if (! $batch) {
                throw new RuntimeException('A completed demo batch is required.');
            }
            $registry = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_accounts')->where('created_by_batch', true)->whereNull('removed_at')->orderBy('record_id')->limit(501)->pluck('record_id');
            if ($registry->count() > 500) {
                throw new RuntimeException('Batch exceeds the reviewed regeneration bound.');
            }
            $accounts = DB::table('billing_accounts')->whereIn('public_id', $registry)->orderBy('id')->lockForUpdate()->get(['id', 'public_id', 'kind', 'owner_user_id']);
            if ($accounts->count() !== $registry->count()) {
                throw new RuntimeException('A registered account is missing; review the batch.');
            }
            $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('p.code', 'free')->where('p.status', 'active')->where('v.interval', 'month')->where('v.amount_minor', 0)->whereNull('v.retired_at')->value('v.id');
            if (! $version) {
                throw new RuntimeException('A configured active zero-cost monthly plan is required.');
            }
            $ids = $accounts->pluck('id');
            $keys = DB::select("SELECT parent.relname AS parent_name,n.nspname AS schema_name,c.relname AS table_name,a.attname AS column_name,target.attname AS target_column,array_length(f.conkey,1) AS key_count FROM pg_constraint f JOIN pg_class parent ON parent.oid=f.confrelid JOIN pg_class c ON c.oid=f.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_attribute a ON a.attrelid=c.oid AND a.attnum=f.conkey[1] JOIN pg_attribute target ON target.attrelid=f.confrelid AND target.attnum=f.confkey[1] WHERE f.contype='f' AND f.confrelid IN ('public.billing_accounts'::regclass,'public.billing_subscriptions'::regclass)");
            $references = null;
            foreach ($keys as $key) {
                if ($key->schema_name !== 'public' || $key->key_count !== 1 || $key->target_column !== 'id' || ! preg_match('/^[a-z_][a-z0-9_]*$/', $key->table_name) || ! preg_match('/^[a-z_][a-z0-9_]*$/', $key->column_name)) {
                    throw new RuntimeException('Unexpected billing reference requires regeneration review.');
                }
                if ($key->parent_name === 'billing_accounts') {
                    $query = DB::table($key->table_name.' as child')->whereIn('child.'.$key->column_name, $ids)->distinct()->select('child.'.$key->column_name.' as account_id');
                } else {
                    $query = DB::table($key->table_name.' as child')->join('billing_subscriptions as subscription', 'subscription.id', '=', 'child.'.$key->column_name)->whereIn('subscription.billing_account_id', $ids)->distinct()->select('subscription.billing_account_id as account_id');
                }
                if ($key->parent_name === 'billing_accounts' && $key->table_name === 'billing_subscriptions' && $key->column_name === 'billing_account_id') {
                    $query->whereNotIn('child.public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_subscriptions')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'));
                } elseif ($key->parent_name === 'billing_subscriptions' && $key->table_name === 'billing_subscription_history' && $key->column_name === 'subscription_id') {
                    $query->where(fn ($q) => $q->whereNull('child.reason')->orWhereNotIn('child.reason', ['Fictional local zero-cost subscription fixture; no payment.', 'Retire fictional local free subscription; preserve account and history.', 'Regenerate fictional local free subscription; no payment.']));
                }
                $references = $references ? $references->unionAll($query) : $query;
            }
            $blocked = ($references?->get() ?? collect())->pluck('account_id')->all();
            $eligible = DB::table('billing_accounts as a')->join('users as u', 'u.id', '=', 'a.owner_user_id')->whereIn('a.id', $ids)->where('a.kind', 'personal')->where('u.status', 'active')
                ->whereNotIn('a.id', $blocked)
                ->whereIn('u.public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'users')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('billing_subscriptions as s')->join('billing_subscription_history as h', 'h.subscription_id', '=', 's.id')->whereColumn('s.billing_account_id', 'a.id')->where('s.status', 'cancelled')->where('h.to_status', 'cancelled')->where('h.reason', 'Retire fictional local free subscription; preserve account and history.')->whereIn('s.public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_subscriptions')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id')))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_subscriptions as s')->whereColumn('s.billing_account_id', 'a.id')->whereIn('s.status', ['pending_activation', 'trialing', 'active', 'past_due', 'scheduled_cancellation']))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_invoices as i')->whereColumn('i.billing_account_id', 'a.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_transactions as t')->whereColumn('t.account_id', 'a.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_entitlement_grants as g')->whereColumn('g.account_id', 'a.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('billing_usage as usage')->whereColumn('usage.billing_account_id', 'a.id'))
                ->orderBy('a.id')->get(['a.id']);
            if ($eligible->isNotEmpty()) {
                $now = now();
                $subscriptions = $eligible->map(fn ($account) => ['public_id' => strtolower((string) Str::ulid()), 'billing_account_id' => $account->id, 'plan_version_id' => $version, 'status' => 'active', 'period_start' => $now, 'period_end' => $now->copy()->addMonth(), 'renewal_at' => null, 'provider' => null, 'created_at' => $now, 'updated_at' => $now])->all();
                DB::table('billing_subscriptions')->insert($subscriptions);
                $new = DB::table('billing_subscriptions')->whereIn('public_id', array_column($subscriptions, 'public_id'))->get(['id', 'public_id']);
                DB::table('demo_seed_records')->insert($new->map(fn ($row) => ['batch_id' => $batch->id, 'resource' => 'billing_subscriptions', 'record_id' => $row->public_id, 'created_by_batch' => true])->all());
                DB::table('billing_subscription_history')->insert($new->map(fn ($row) => ['subscription_id' => $row->id, 'from_status' => null, 'to_status' => 'active', 'actor_user_id' => $actor->id, 'reason' => 'Regenerate fictional local free subscription; no payment.', 'created_at' => $now])->all());
                $this->audit->record($actor, 'demo.free_subscriptions_regenerated', 'demo_batch', $batch->id, [], ['count' => $new->count()], 'Regenerate local demo subscriptions on retained accounts.');
            }

            return ['created' => $eligible->count(), 'skipped' => $accounts->count() - $eligible->count()];
        });
    }
}
