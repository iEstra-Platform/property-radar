<?php

use App\Modules\Billing\Presentation\BillingAdministrationController;
use App\Modules\Billing\Presentation\BillingController;
use App\Modules\Billing\Presentation\DemoPaymentController;
use App\Modules\Billing\Presentation\PayMongoWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('billing/plans', [BillingController::class, 'plans']);
Route::post('webhooks/paymongo', PayMongoWebhookController::class)->middleware('throttle:api');
Route::middleware(['auth:sanctum', 'identity.session', 'verified'])->prefix('billing')->group(function () {
    Route::get('account', [BillingController::class, 'summary']);
    Route::post('checkout', [BillingController::class, 'checkout'])->middleware('throttle:security');
    Route::get('demo/availability', [DemoPaymentController::class, 'availability']);
    Route::post('demo/checkout', [DemoPaymentController::class, 'checkout'])->middleware('throttle:security');
    Route::post('demo/checkout/{attempt}', [DemoPaymentController::class, 'outcome'])->whereUuid('attempt')->middleware('throttle:security');
    Route::post('subscription/cancel', [BillingController::class, 'cancel'])->middleware(['throttle:security', 'recent-auth']);
    Route::get('invoices', [BillingController::class, 'invoices']);
    Route::get('payments', [BillingController::class, 'payments']);
});
Route::prefix('admin/billing')->middleware(['auth:sanctum', 'identity.session', 'verified', 'administrator'])->group(function () {
    foreach (['plans' => 'billing.read', 'plan-versions' => 'billing.read', 'features' => 'billing.read', 'grants' => 'billing.read', 'accounts' => 'billing.read', 'subscriptions' => 'billing.read', 'invoices' => 'billing.read', 'payments' => 'billing.read', 'refunds' => 'billing.refunds.manage', 'webhook-events' => 'billing.read', 'reconciliation-exceptions' => 'billing.reconciliation.read'] as $resource => $permission) {
        Route::get($resource, [BillingAdministrationController::class, 'index'])->defaults('resource', $resource)->middleware('permission:'.$permission);
    }
    Route::post('plans/{plan}/price', [BillingAdministrationController::class, 'changePrice'])->whereUlid('plan')->middleware(['permission:billing.plans.manage', 'recent-auth', 'throttle:security']);
    Route::patch('plans/{plan}', [BillingAdministrationController::class, 'updatePlan'])->whereUlid('plan')->middleware(['permission:billing.plans.manage', 'recent-auth', 'throttle:security']);
    Route::post('accounts/{account}/grants', [BillingAdministrationController::class, 'grant'])->whereUlid('account')->middleware(['permission:billing.grants.manage', 'recent-auth', 'throttle:security']);
    Route::delete('grants/{grant}', [BillingAdministrationController::class, 'revokeGrant'])->whereUlid('grant')->middleware(['permission:billing.grants.manage', 'recent-auth', 'throttle:security']);
});
