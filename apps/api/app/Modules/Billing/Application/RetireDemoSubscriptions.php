<?php

namespace App\Modules\Billing\Application;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Application\PrivilegedAccess;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Conservatively retire untouched, free fixture subscriptions; never delete history. */
final class RetireDemoSubscriptions
{
    public function __construct(private DemoGuard $guard, private SecurityAudit $audit) {}

    /** @return array{eligible:int,blocked:int,retired:int,dry_run:bool} */
    public function run(User $actor, bool $dryRun): array
    {
        $this->guard->assertSafe();
        PrivilegedAccess::authorize($actor, 'billing.grants.manage');

        return DB::transaction(function () use ($actor, $dryRun) {
            if (! DB::selectOne('SELECT pg_try_advisory_xact_lock(73120) AS locked')->locked) {
                throw new RuntimeException('Another demo operation is running.');
            }
            $batch = DB::table('demo_seed_batches')->where('status', 'completed')->orderByDesc('started_at')->lockForUpdate()->first();
            if (! $batch) {
                throw new RuntimeException('A completed demo batch is required.');
            }
            $registered = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_subscriptions')->where('created_by_batch', true)->whereNull('removed_at')->orderBy('record_id')->limit(501)->pluck('record_id');
            if ($registered->count() > 500) {
                throw new RuntimeException('Batch exceeds the reviewed retirement bound.');
            }
            $accountIds = DB::table('billing_subscriptions')->whereIn('public_id', $registered)->distinct()->orderBy('billing_account_id')->pluck('billing_account_id');
            DB::table('billing_accounts')->whereIn('id', $accountIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $rows = DB::table('billing_subscriptions as s')->join('billing_accounts as a', 'a.id', '=', 's.billing_account_id')->join('billing_plan_versions as v', 'v.id', '=', 's.plan_version_id')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->whereIn('s.public_id', $registered)->orderBy('s.id')->lock('FOR UPDATE OF s')->get(['s.id', 's.public_id', 's.status', 's.provider', 's.billing_account_id', 'a.public_id as account_public_id', 'a.owner_user_id', 'a.kind', 'v.amount_minor', 'p.code']);
            if ($rows->count() !== $registered->count()) {
                throw new RuntimeException('A registered subscription is missing; review the batch.');
            }
            $blocked = [];
            $parents = ['billing_accounts' => $accountIds, 'billing_subscriptions' => $rows->pluck('id')];
            $keys = DB::select("SELECT parent.relname AS parent_name,n.nspname AS schema_name,c.relname AS table_name,a.attname AS column_name,target.attname AS target_column,array_length(f.conkey,1) AS key_count FROM pg_constraint f JOIN pg_class parent ON parent.oid=f.confrelid JOIN pg_class c ON c.oid=f.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_attribute a ON a.attrelid=c.oid AND a.attnum=f.conkey[1] JOIN pg_attribute target ON target.attrelid=f.confrelid AND target.attnum=f.confkey[1] WHERE f.contype='f' AND f.confrelid IN ('public.billing_accounts'::regclass,'public.billing_subscriptions'::regclass)");
            $references = null;
            foreach ($keys as $key) {
                $parent = $key->parent_name;
                if ($key->schema_name !== 'public' || $key->key_count !== 1 || $key->target_column !== 'id' || ! preg_match('/^[a-z_][a-z0-9_]*$/', $key->table_name) || ! preg_match('/^[a-z_][a-z0-9_]*$/', $key->column_name)) {
                    throw new RuntimeException('Unexpected billing reference requires retirement review.');
                }
                $query = DB::table($key->table_name.' as child')->whereIn('child.'.$key->column_name, $parents[$parent])->distinct()->selectRaw('? as parent_name, child.'.$key->column_name.' as referenced_id', [$parent]);
                if ($parent === 'billing_accounts' && $key->table_name === 'billing_subscriptions' && $key->column_name === 'billing_account_id') {
                    $query->whereNotIn('child.public_id', $registered);
                } elseif ($parent === 'billing_subscriptions' && $key->table_name === 'billing_subscription_history' && $key->column_name === 'subscription_id') {
                    $query->where(fn ($q) => $q->whereNull('child.reason')->orWhereNotIn('child.reason', ['Fictional local zero-cost subscription fixture; no payment.', 'Regenerate fictional local free subscription; no payment.']));
                }
                $references = $references ? $references->unionAll($query) : $query;
            }
            foreach ($references?->get() ?? [] as $reference) {
                $blocked[$reference->parent_name][(int) $reference->referenced_id] = true;
            }
            $ownedAccounts = DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_accounts')->where('created_by_batch', true)->whereNull('removed_at')->pluck('record_id')->all();
            $ownedUsers = DB::table('users')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'users')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))->pluck('id')->all();
            $ownedFree = $rows->filter(fn ($row) => $row->provider === null && $row->kind === 'personal' && $row->code === 'free' && (int) $row->amount_minor === 0 && in_array($row->account_public_id, $ownedAccounts, true) && in_array($row->owner_user_id, $ownedUsers, true));
            $eligible = $ownedFree->filter(fn ($row) => $row->status === 'active' && ! isset($blocked['billing_accounts'][(int) $row->billing_account_id]) && ! isset($blocked['billing_subscriptions'][(int) $row->id]));
            $retired = $ownedFree->where('status', 'cancelled')->count();
            if (! $dryRun && $eligible->isNotEmpty()) {
                $reason = 'Retire fictional local free subscription; preserve account and history.';
                DB::table('billing_subscriptions')->whereIn('id', $eligible->pluck('id'))->update(['status' => 'cancelled', 'cancel_requested_at' => now(), 'cancel_at' => now(), 'renewal_at' => null, 'updated_at' => now()]);
                DB::table('billing_subscription_history')->insert($eligible->map(fn ($row) => ['subscription_id' => $row->id, 'from_status' => 'active', 'to_status' => 'cancelled', 'actor_user_id' => $actor->id, 'reason' => $reason, 'created_at' => now()])->all());
                $this->audit->record($actor, 'demo.free_subscriptions_retired', 'demo_batch', $batch->id, [], ['count' => $eligible->count()], $reason);
            }

            return ['eligible' => $eligible->count(), 'blocked' => $rows->count() - $eligible->count() - $retired, 'retired' => $retired, 'dry_run' => $dryRun];
        });
    }
}
