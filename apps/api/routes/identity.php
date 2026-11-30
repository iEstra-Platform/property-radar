<?php

use App\Modules\Identity\Presentation\AccountController;
use App\Modules\Identity\Presentation\AuthController;
use App\Modules\Identity\Presentation\MfaController;
use App\Modules\Identity\Presentation\OrganizationController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::get('options', [AuthController::class, 'options']);
    Route::middleware(['identity.first-party', 'throttle:authentication'])->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgot']);
        Route::post('reset-password', [AuthController::class, 'reset']);
    });
    Route::middleware(['auth:sanctum', 'identity.session:bootstrap'])->group(function () {
        Route::get('state', [AuthController::class, 'state']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::middleware('throttle:security')->group(function () {
            Route::post('confirm-password', [AuthController::class, 'confirmPassword']);
            Route::post('email/verification-notification', [AuthController::class, 'resend']);
            Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verify'])->middleware('signed:relative')->name('verification.verify');
            Route::post('mfa/enroll', [MfaController::class, 'enroll']);
            Route::post('mfa/confirm', [MfaController::class, 'confirm']);
            Route::post('mfa/challenge', [MfaController::class, 'challenge']);
            Route::post('mfa/disable', [MfaController::class, 'disable'])->middleware('identity.session');
            Route::post('mfa/recovery-codes', [MfaController::class, 'recovery'])->middleware('identity.session');
        });
    });
});
Route::middleware(['auth:sanctum', 'identity.session'])->prefix('account')->group(function () {
    Route::get('profile', [AccountController::class, 'profile']);
    Route::patch('profile', [AccountController::class, 'update'])->middleware('throttle:security');
    Route::post('password', [AccountController::class, 'password'])->middleware('throttle:security');
    Route::get('sessions', [AccountController::class, 'sessions']);
    Route::delete('sessions/{id}', [AccountController::class, 'revoke'])->middleware('throttle:security');
    Route::delete('sessions', [AccountController::class, 'revokeAll'])->middleware('throttle:security');
    Route::post('deactivate', [AccountController::class, 'deactivate'])->middleware('throttle:security');
    Route::post('deletion-request', [AccountController::class, 'deletion'])->middleware('throttle:security');
    Route::get('preferences', [AccountController::class, 'preferences']);
    Route::put('preferences', [AccountController::class, 'updatePreferences']);
    Route::get('entitlements', [AccountController::class, 'entitlements']);
    Route::get('saved-properties', [AccountController::class, 'saved']);
    Route::get('activity', [AccountController::class, 'activity']);
});
Route::middleware(['auth:sanctum', 'identity.session', 'verified', 'entitled-api'])->prefix('organizations')->group(function () {
    Route::get('/', [OrganizationController::class, 'index']);
    Route::post('/', [OrganizationController::class, 'create']);
    Route::post('invitations/accept', [OrganizationController::class, 'accept'])->middleware('throttle:security');
    Route::get('{id}', [OrganizationController::class, 'show']);
    Route::patch('{id}', [OrganizationController::class, 'update']);
    Route::post('{id}/switch', [OrganizationController::class, 'switch']);
    Route::get('{id}/members', [OrganizationController::class, 'members']);
    Route::get('{id}/invitations', [OrganizationController::class, 'invitations']);
    Route::post('{id}/invitations', [OrganizationController::class, 'invite'])->middleware('throttle:security');
    Route::delete('{id}/invitations/{invitation}', [OrganizationController::class, 'revokeInvitation']);
    Route::patch('{id}/members/{member}', [OrganizationController::class, 'member']);
    Route::delete('{id}/members/{member}', [OrganizationController::class, 'removeMember']);
    Route::post('{id}/transfer-ownership', [OrganizationController::class, 'transfer'])->middleware('throttle:security');
    Route::post('{id}/verification', [OrganizationController::class, 'verification'])->middleware('throttle:security');
});
