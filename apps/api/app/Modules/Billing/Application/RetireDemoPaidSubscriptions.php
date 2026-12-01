<?php

namespace App\Modules\Billing\Application;

use App\Modules\Demo\Application\DemoGuard;
use App\Modules\Identity\Application\PrivilegedAccess;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** End demo-only paid access while preserving every immutable billing record. */
final class RetireDemoPaidSubscriptions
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
            $paidDemo = fn ($q) => $q->selectRaw('1')->from('billing_invoices as i')->join('billing_payment_attempts as attempt', 'attempt.invoice_id', '=', 'i.id')->whereColumn('i.subscription_id', 's.id')->where('attempt.provider', 'local_demo')->where('attempt.status', 'paid')->whereIn('i.public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_invoices')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))->whereIn('attempt.public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'billing_payment_attempts')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))->whereExists(fn ($transaction) => $transaction->selectRaw('1')->from('billing_transactions as t')->whereColumn('t.invoice_id', 'i.id')->where('t.provider', 'local_demo')->where('t.transaction_type', 'charge')->where('t.status', 'confirmed'));
            $rows = DB::table('billing_subscriptions as s')->join('billing_accounts as a', 'a.id', '=', 's.billing_account_id')
                ->whereIn('s.public_id', $registered)->where('s.provider', 'local_demo')->where('a.kind', 'personal')->whereExists($paidDemo)
                ->orderBy('s.id')->lock('FOR UPDATE OF s')->get(['s.id', 's.public_id', 's.status', 's.billing_account_id', 'a.owner_user_id']);
            $ownedUserIds = DB::table('users')->whereIn('public_id', DB::table('demo_seed_records')->where('batch_id', $batch->id)->where('resource', 'users')->where('created_by_batch', true)->whereNull('removed_at')->select('record_id'))->pluck('id')->all();
            $owned = $rows->filter(fn ($row) => in_array((int) $row->owner_user_id, array_map('intval', $ownedUserIds), true));
            $eligible = $owned->filter(fn ($row) => in_array($row->status, ['active', 'past_due', 'scheduled_cancellation'], true));
            $retired = $owned->where('status', 'cancelled')->count();
            if (! $dryRun && $eligible->isNotEmpty()) {
                $now = now();
                $reason = 'Retire paid local demo subscription; preserve invoice, payment, ledger, and history.';
                DB::table('billing_subscriptions')->whereIn('id', $eligible->pluck('id'))->update(['status' => 'cancelled', 'cancel_requested_at' => $now, 'cancel_at' => $now, 'renewal_at' => null, 'updated_at' => $now]);
                DB::table('billing_subscription_history')->insert($eligible->map(fn ($row) => ['subscription_id' => $row->id, 'from_status' => $row->status, 'to_status' => 'cancelled', 'actor_user_id' => $actor->id, 'reason' => $reason, 'created_at' => $now])->all());
                $this->audit->record($actor, 'demo.paid_subscriptions_retired', 'demo_batch', $batch->id, [], ['count' => $eligible->count()], $reason);
            }

            return ['eligible' => $eligible->count(), 'blocked' => $rows->count() - $eligible->count() - $retired, 'retired' => $retired, 'dry_run' => $dryRun];
        });
    }
}
