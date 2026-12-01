<?php

namespace App\Modules\Billing\Presentation;

use App\Modules\Billing\Application\DemoPayment;
use App\Modules\Billing\Infrastructure\LocalDemoGateway;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DemoPaymentController
{
    public function availability(Request $request, LocalDemoGateway $gateway): JsonResponse
    {
        try {
            $gateway->assertAvailable();
        } catch (RuntimeException) {
            return ApiResponse::success(['available' => false]);
        }

        $available = DB::table('demo_seed_records as r')->join('demo_seed_batches as b', 'b.id', '=', 'r.batch_id')->where('b.status', 'completed')->where('r.resource', 'users')->where('r.record_id', $request->user()->public_id)->where('r.created_by_batch', true)->whereNull('r.removed_at')->exists();

        $pending = $available ? DB::table('billing_payment_attempts as a')->join('billing_invoices as i', 'i.id', '=', 'a.invoice_id')->join('billing_accounts as b', 'b.id', '=', 'i.billing_account_id')->join('demo_seed_records as r', fn ($q) => $q->on('r.record_id', '=', 'a.public_id')->where('r.resource', 'billing_payment_attempts')->where('r.created_by_batch', true)->whereNull('r.removed_at'))->join('demo_seed_batches as batch', fn ($q) => $q->on('batch.id', '=', 'r.batch_id')->where('batch.status', 'completed'))->where('b.owner_user_id', $request->user()->id)->where('b.kind', 'personal')->where('a.provider', 'local_demo')->where('a.status', 'pending')->orderByDesc('a.id')->first(['a.idempotency_key as attempt', 'i.invoice_number', 'i.total_minor as amount_minor', 'i.currency']) : null;

        return ApiResponse::success(['available' => $available, 'pending_checkout' => $pending]);
    }

    public function checkout(Request $request, DemoPayment $payment): JsonResponse
    {
        $input = $request->validate(['price_id' => ['required', 'ulid']]);

        return ApiResponse::success($payment->checkout($request->user(), $input['price_id']), 201);
    }

    public function outcome(Request $request, string $attempt, DemoPayment $payment): JsonResponse
    {
        $input = $request->validate(['outcome' => ['required', 'in:success,failure,pending,cancelled']]);

        return ApiResponse::success($payment->outcome($request->user(), $attempt, $input['outcome']));
    }
}
