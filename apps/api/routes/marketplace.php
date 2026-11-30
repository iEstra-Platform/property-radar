<?php

use App\Modules\Marketplace\Presentation\BusinessPortalController;
use App\Modules\Marketplace\Presentation\MarketingConsentController;
use App\Modules\Marketplace\Presentation\PublicMarketplaceController;
use Illuminate\Support\Facades\Route;

Route::get('marketplace/service-providers', [PublicMarketplaceController::class, 'providers']);
Route::middleware(['auth:sanctum', 'identity.session', 'verified'])->group(function () {
    Route::get('account/marketing-consents', [MarketingConsentController::class, 'index']);
    Route::put('account/marketing-consents', [MarketingConsentController::class, 'update'])->middleware('throttle:security');
    Route::prefix('organizations/{id}/portal')->whereUlid('id')->group(function () {
        Route::get('profile', [BusinessPortalController::class, 'profile']);
        Route::put('profile', [BusinessPortalController::class, 'saveProfile'])->middleware(['recent-auth', 'throttle:security']);
        Route::get('listings', [BusinessPortalController::class, 'listings']);
        Route::get('inquiries', [BusinessPortalController::class, 'inquiries']);
        Route::get('inquiries/{inquiry}', [BusinessPortalController::class, 'inquiry'])->whereUlid('inquiry');
        Route::patch('inquiries/{inquiry}', [BusinessPortalController::class, 'updateInquiry'])->whereUlid('inquiry')->middleware(['recent-auth', 'throttle:security']);
    });
});
Route::prefix('admin/marketplace')->middleware(['auth:sanctum', 'identity.session', 'verified', 'administrator', 'permission:verification.read'])->group(function () {
    Route::get('business-profiles', [PublicMarketplaceController::class, 'adminProfiles']);
    Route::patch('business-profiles/{profile}/review', [PublicMarketplaceController::class, 'reviewProfile'])->whereUlid('profile')->middleware(['permission:verification.review', 'recent-auth', 'throttle:security']);
});
