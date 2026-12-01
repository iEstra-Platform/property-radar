<?php

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Infrastructure\LocalDemoGateway;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Creates and processes payments exclusively for registered local demo accounts. */
final class DemoPayment
{
    public function __construct(private LocalDemoGateway $gateway, private ConfirmPaidInvoice $confirm, private SecurityAudit $audit) {}

    /** @return array{attempt:string,invoice_number:string,amount_minor:int,currency:string} */
    public function checkout(User $user, string $priceId): array
    {
        $this->gateway->assertAvailable();

        return DB::transaction(function () use ($user, $priceId) {
            $batch = DB::table('demo_seed_batches as b')->join('demo_seed_records as r', 'r.batch_id', '=', 'b.id')->where('b.status', 'completed')->where('r.resource', 'users')->where('r.record_id', $user->public_id)->where('r.created_by_batch', true)->whereNull('r.removed_at')->orderByDesc('b.started_at')->value('b.id');
            abort_unless($batch, 404);
            $account = DB::table('billing_accounts')->where('owner_user_id', $user->id)->where('kind', 'personal')->where('status', 'active')->whereIn('public_id', $this->registry($batch, 'billing_accounts'))->lockForUpdate()->first();
            abort_unless($account !== null, 404);
            $version = DB::table('billing_plan_versions as v')->join('billing_plans as p', 'p.id', '=', 'v.plan_id')->where('v.public_id', $priceId)->where('p.status', 'active')->whereNull('v.retired_at')->where('v.amount_minor', '>', 0)->first(['v.*', 'p.name']);
            abort_unless($version !== null, 422, 'Select an available paid plan.');
            abort_if(DB::table('billing_subscriptions')->where('billing_account_id', $account->id)->whereIn('status', ['pending_activation', 'trialing', 'active', 'past_due', 'scheduled_cancellation'])->exists(), 409, 'Retire the current demo subscription before starting checkout.');
            $subscription = DB::table('billing_subscriptions')->insertGetId(['billing_account_id' => $account->id, 'plan_version_id' => $version->id, 'status' => 'pending_activation']);
            DB::table('billing_subscription_history')->insert(['subscription_id' => $subscription, 'to_status' => 'pending_activation', 'actor_user_id' => $user->id, 'reason' => 'Fictional local demo checkout; no payment.']);
            $invoice = DB::table('billing_invoices')->insertGetId(['invoice_number' => 'DEMO-'.Str::ulid(), 'billing_account_id' => $account->id, 'subscription_id' => $subscription, 'plan_version_id' => $version->id, 'status' => 'open', 'currency' => $version->currency, 'subtotal_minor' => $version->amount_minor, 'total_minor' => $version->amount_minor, 'due_at' => now()->addDay(), 'billing_snapshot' => json_encode(['plan_name' => $version->name, 'interval' => $version->interval, 'demo' => true], JSON_THROW_ON_ERROR)]);
            DB::table('billing_invoice_items')->insert(['invoice_id' => $invoice, 'description' => 'Demo '.$version->name.' subscription', 'quantity' => 1, 'unit_amount_minor' => $version->amount_minor, 'amount_minor' => $version->amount_minor]);
            $key = (string) Str::uuid();
            $checkout = $this->gateway->createCheckout([['name' => $version->name, 'amount' => (int) $version->amount_minor, 'currency' => $version->currency, 'quantity' => 1]], 'demo', $key);
            $attempt = DB::table('billing_payment_attempts')->insertGetId(['invoice_id' => $invoice, 'provider' => 'local_demo', 'idempotency_key' => $key, 'provider_checkout_ref' => $checkout['id'], 'checkout_url' => $checkout['url'], 'status' => 'pending', 'expires_at' => now()->addDay()]);
            foreach (['billing_subscriptions' => $subscription, 'billing_invoices' => $invoice, 'billing_payment_attempts' => $attempt] as $table => $id) {
                DB::table('demo_seed_records')->insert(['batch_id' => $batch, 'resource' => $table, 'record_id' => DB::table($table)->where('id', $id)->value('public_id'), 'created_by_batch' => true]);
            }
            $this->audit->record($user, 'demo.checkout_created', 'invoice', DB::table('billing_invoices')->where('id', $invoice)->value('public_id'), [], ['provider' => 'local_demo'], 'Fictional local demo checkout.');

            return ['attempt' => $key, 'invoice_number' => DB::table('billing_invoices')->where('id', $invoice)->value('invoice_number'), 'amount_minor' => (int) $version->amount_minor, 'currency' => $version->currency];
        });
    }

    /** @return array{status:string} */
    public function outcome(User $user, string $key, string $outcome): array
    {
        $this->gateway->assertAvailable();
        $attempt = DB::table('billing_payment_attempts as a')->join('billing_invoices as i', 'i.id', '=', 'a.invoice_id')->join('billing_accounts as b', 'b.id', '=', 'i.billing_account_id')->where('a.idempotency_key', $key)->where('a.provider', 'local_demo')->where('b.owner_user_id', $user->id)->first(['a.public_id as attempt', 'i.public_id as invoice', 'i.total_minor', 'i.currency']);
        abort_unless($attempt !== null, 404);
        $payload = json_encode(['key' => $key, 'attempt' => $attempt->attempt, 'invoice' => $attempt->invoice, 'account' => $user->public_id, 'amount' => (int) $attempt->total_minor, 'currency' => $attempt->currency, 'outcome' => $outcome], JSON_THROW_ON_ERROR);

        return $this->processEvent($user, $payload, $this->gateway->sign($payload));
    }

    /** @return array{status:string} Process a signed local event through the simulator path. */
    public function processEvent(User $user, string $payload, string $signature): array
    {
        if (! $this->gateway->verifyWebhook($payload, $signature, 'test')) {
            throw new RuntimeException('demo_event_signature_invalid');
        }
        $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($data) || ! is_string($data['key'] ?? null) || ! is_string($data['outcome'] ?? null)) {
            throw new RuntimeException('demo_event_invalid');
        }

        $eventReference = 'demo_'.hash('sha256', $payload);
        DB::table('billing_webhook_events')->insertOrIgnore(['provider' => 'local_demo', 'environment' => 'test', 'provider_event_id' => $eventReference, 'event_type' => 'demo.payment.'.$data['outcome'], 'payload' => json_encode(['raw' => $payload, 'signature' => $signature], JSON_THROW_ON_ERROR), 'status' => 'queued']);
        $eventId = DB::table('billing_webhook_events')->where('provider', 'local_demo')->where('environment', 'test')->where('provider_event_id', $eventReference)->value('id');

        $event = DB::table('billing_webhook_events')->where('id', $eventId)->firstOrFail();
        if (in_array($event->status, ['ignored', 'failed'], true) || ($event->status !== 'processed' && $event->attempts >= 5)) {
            throw new RuntimeException('demo_event_retry_limit');
        }
        if ($event->status !== 'processed' && DB::table('billing_webhook_events')->where('id', $eventId)->where('status', 'queued')->where('attempts', '<', 5)->increment('attempts') !== 1) {
            throw new RuntimeException('demo_event_retry_limit');
        }
        try {
            return $this->process($user, $data['key'], $data['outcome'], $payload, $signature, $eventId);
        } catch (\Throwable $exception) {
            $terminal = $exception instanceof HttpException || ($exception instanceof RuntimeException && in_array($exception->getMessage(), ['demo_event_binding_mismatch', 'demo_event_payment_conflict'], true));
            DB::table('billing_webhook_events')->where('id', $eventId)->where('status', 'queued')->update(['status' => $terminal ? 'ignored' : 'queued', 'failure_code' => $terminal ? 'invalid_event' : 'processing_error']);
            throw $exception;
        }
    }

    /** @return array{status:string} Retry one previously authenticated local event. */
    public function retryEvent(int $eventId): array
    {
        $this->gateway->assertAvailable();
        $event = DB::table('billing_webhook_events')->where('id', $eventId)->where('provider', 'local_demo')->where('environment', 'test')->where('status', 'queued')->firstOrFail();
        $envelope = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($envelope) || ! is_string($envelope['raw'] ?? null) || ! is_string($envelope['signature'] ?? null) || ! $this->gateway->verifyWebhook($envelope['raw'], $envelope['signature'], 'test')) {
            throw new RuntimeException('demo_event_signature_invalid');
        }
        $data = json_decode($envelope['raw'], true, flags: JSON_THROW_ON_ERROR);
        $user = User::where('public_id', $data['account'] ?? null)->firstOrFail();

        return $this->processEvent($user, $envelope['raw'], $envelope['signature']);
    }

    /** @return array{status:string} */
    private function process(User $user, string $key, string $outcome, string $payload, string $signature, int $eventId): array
    {
        $this->gateway->assertAvailable();
        if (! in_array($outcome, ['success', 'failure', 'pending', 'cancelled'], true)) {
            throw new RuntimeException('Invalid demo payment outcome.');
        }

        return DB::transaction(function () use ($user, $key, $outcome, $payload, $signature, $eventId) {
            $event = DB::table('billing_webhook_events')->where('id', $eventId)->lockForUpdate()->firstOrFail();
            $attempt = DB::table('billing_payment_attempts as a')->join('billing_invoices as i', 'i.id', '=', 'a.invoice_id')->join('billing_accounts as b', 'b.id', '=', 'i.billing_account_id')->join('users as u', 'u.id', '=', 'b.owner_user_id')->join('demo_seed_records as r', fn ($q) => $q->on('r.record_id', '=', 'a.public_id')->where('r.resource', 'billing_payment_attempts')->where('r.created_by_batch', true)->whereNull('r.removed_at'))->join('demo_seed_batches as batch', fn ($q) => $q->on('batch.id', '=', 'r.batch_id')->where('batch.status', 'completed'))->where('a.idempotency_key', $key)->where('a.provider', 'local_demo')->where('b.kind', 'personal')->where('b.owner_user_id', $user->id)->whereIn('b.public_id', $this->registryColumn('r.batch_id', 'billing_accounts'))->whereIn('i.public_id', $this->registryColumn('r.batch_id', 'billing_invoices'))->whereIn('u.public_id', $this->registryColumn('r.batch_id', 'users'))->lock('FOR UPDATE OF a, i, b')->first(['a.id', 'a.public_id', 'a.status', 'a.expires_at', 'i.id as invoice_id', 'r.batch_id']);
            abort_unless($attempt !== null, 404);
            $invoice = DB::table('billing_invoices')->where('id', $attempt->invoice_id)->firstOrFail();
            abort_unless(DB::table('billing_subscriptions')->where('id', $invoice->subscription_id)->where('billing_account_id', $invoice->billing_account_id)->whereIn('public_id', $this->registry($attempt->batch_id, 'billing_subscriptions'))->exists(), 409, 'The demo subscription is not registered to this batch.');
            $expected = ['key' => $key, 'attempt' => $attempt->public_id, 'invoice' => $invoice->public_id, 'account' => $user->public_id, 'amount' => (int) $invoice->total_minor, 'currency' => $invoice->currency, 'outcome' => $outcome];
            if (! $this->gateway->verifyWebhook($payload, $signature, 'test')) {
                throw new RuntimeException('demo_event_signature_invalid');
            }
            if (json_decode($payload, true, flags: JSON_THROW_ON_ERROR) !== $expected) {
                throw new RuntimeException('demo_event_binding_mismatch');
            }
            if ($event->status === 'processed') {
                return ['status' => $outcome === 'success' ? 'paid' : $outcome];
            }
            if ($attempt->status === 'paid' && $outcome === 'success') {
                throw new RuntimeException('demo_event_payment_conflict');
            }
            abort_unless($attempt->status === 'pending' && ($outcome === 'cancelled' || now()->lt($attempt->expires_at)), 409, 'This demo checkout is no longer pending.');
            if ($outcome === 'success') {
                $this->confirm->handle($invoice, 'local_demo', 'demo_'.$attempt->public_id, (int) $invoice->total_minor, $invoice->currency, ['source' => ['type' => 'demo']], $attempt->id);
                $transaction = DB::table('billing_transactions')->where('provider', 'local_demo')->where('provider_transaction_ref', 'demo_'.$attempt->public_id)->value('public_id');
                DB::table('demo_seed_records')->insert(['batch_id' => $attempt->batch_id, 'resource' => 'billing_transactions', 'record_id' => $transaction, 'created_by_batch' => true]);
            } elseif (in_array($outcome, ['failure', 'cancelled'], true)) {
                DB::table('billing_payment_attempts')->where('id', $attempt->id)->update(['status' => $outcome === 'failure' ? 'failed' : 'cancelled', 'updated_at' => now()]);
                DB::table('billing_invoices')->where('id', $invoice->id)->update(['status' => 'void', 'updated_at' => now()]);
                DB::table('billing_subscriptions')->where('id', $invoice->subscription_id)->where('status', 'pending_activation')->update(['status' => 'cancelled', 'updated_at' => now()]);
                DB::table('billing_subscription_history')->insert(['subscription_id' => $invoice->subscription_id, 'from_status' => 'pending_activation', 'to_status' => 'cancelled', 'actor_user_id' => $user->id, 'reason' => 'Fictional local demo checkout '.$outcome.'.']);
            }
            DB::table('billing_webhook_events')->where('id', $eventId)->update(['status' => 'processed', 'processed_at' => now(), 'failure_code' => null]);
            $this->audit->record($user, 'demo.payment_'.$outcome, 'invoice', $invoice->public_id, [], ['provider' => 'local_demo', 'event_id' => $eventId], 'Fictional local payment event; no real charge.');

            return ['status' => $outcome === 'success' ? 'paid' : $outcome];
        });
    }

    private function registry(string $batch, string $resource): Builder
    {
        return DB::table('demo_seed_records')->where('batch_id', $batch)->where('resource', $resource)->where('created_by_batch', true)->whereNull('removed_at')->select('record_id');
    }

    private function registryColumn(string $batchColumn, string $resource): Builder
    {
        return DB::table('demo_seed_records as owned')->whereColumn('owned.batch_id', $batchColumn)->where('owned.resource', $resource)->where('owned.created_by_batch', true)->whereNull('owned.removed_at')->select('owned.record_id');
    }
}
