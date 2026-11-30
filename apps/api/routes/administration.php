<?php

use App\Modules\Administration\Presentation\AdministrationController as Controller;
use App\Modules\Reporting\Presentation\ReportExportController;
use App\Modules\Reporting\Presentation\ReportingController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(['auth:sanctum', 'identity.session', 'verified', 'administrator'])->group(function () {
    foreach (['users' => 'users.read', 'administrators' => 'users.read', 'organizations' => 'organizations.read', 'roles' => 'roles.read', 'account-activity' => 'activity.read', 'verification-requests' => 'verification.read', 'audit-logs' => 'audit.read'] as $resource => $permission) {
        Route::get($resource, [Controller::class, 'index'])->defaults('resource', $resource)->middleware('permission:'.$permission);
    }
    Route::get('users/{id}', [Controller::class, 'user'])->middleware('permission:users.read');
    Route::get('users/{id}/history/{section}', [Controller::class, 'userHistory'])->whereIn('section', ['subscriptions', 'payments', 'invoices', 'usage'])->middleware(['permission:users.read', 'permission:billing.read']);
    foreach (['suspend' => 'users.status', 'reactivate' => 'users.status', 'revoke-sessions' => 'users.sessions', 'roles' => 'users.roles'] as $action => $permission) {
        Route::post('users/{id}/'.$action, [Controller::class, 'userAction'])->defaults('action', $action)->middleware(['permission:'.$permission, 'recent-auth']);
    }
    Route::get('roles/{id}', [Controller::class, 'role'])->middleware('permission:roles.read');
    Route::put('roles/{id}', [Controller::class, 'updateRole'])->middleware(['permission:roles.manage', 'recent-auth']);
    Route::patch('organizations/{id}', [Controller::class, 'organization'])->middleware(['permission:organizations.manage', 'recent-auth']);
    Route::post('verification-requests/{id}/review', [Controller::class, 'review'])->middleware(['permission:verification.review', 'recent-auth']);
    Route::prefix('reports')->middleware('permission:reporting.read')->group(function () {
        Route::get('overview', [ReportingController::class, 'overview']);
        Route::get('transactions', [ReportingController::class, 'transactions']);
        Route::get('transactions/{id}', [ReportingController::class, 'transaction']);
        Route::get('exports', [ReportExportController::class, 'index']);
        Route::post('exports', [ReportExportController::class, 'store'])->middleware(['permission:reporting.export', 'recent-auth', 'throttle:security']);
        Route::get('exports/{id}/download', [ReportExportController::class, 'download'])->middleware('permission:reporting.export');
    });
});
