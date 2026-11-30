<?php

use App\Modules\CondoRadar\Application\Discovery;
use App\Modules\CondoRadar\Presentation\AdministrationController;
use App\Modules\CondoRadar\Presentation\ProjectMediaController;
use Illuminate\Support\Facades\Route;

Route::prefix('condos')->group(function () {
    Route::get('/', [Discovery::class, 'index']);
    Route::get('comparison', [Discovery::class, 'compare']);
    Route::get('lookups/{resource}', [Discovery::class, 'lookup'])->whereIn('resource', ['developers', 'cities', 'unit-types']);
    Route::get('media/{id}', [ProjectMediaController::class, 'show'])->whereUlid('id');
    Route::get('developers', [Discovery::class, 'developers']);
    Route::middleware(['auth:sanctum', 'identity.session', 'verified'])->group(function () {
        Route::get('saved', [Discovery::class, 'saved']);
        Route::post('{id}/save', [Discovery::class, 'save'])->whereUlid('id')->middleware('throttle:security');
        Route::delete('{id}/save', [Discovery::class, 'unsave'])->whereUlid('id')->middleware('throttle:security');
    });
    Route::get('{slug}/sections/{section}', [Discovery::class, 'section'])->whereIn('section', ['amenities', 'towers', 'unit-types', 'offers', 'payments', 'timeline', 'documents', 'promotions']);
    Route::get('{slug}', [Discovery::class, 'show']);
});
Route::prefix('developers')->get('/', [Discovery::class, 'developers']);
Route::get('developers/{slug}', [Discovery::class, 'developer']);
Route::prefix('admin/condo')->middleware(['auth:sanctum', 'identity.session', 'verified', 'administrator', 'permission:condo.read'])->group(function () {
    Route::get('lookups/{resource}', [AdministrationController::class, 'lookup'])->whereIn('resource', ['developers', 'developments', 'towers', 'unit-types', 'offers', 'sources', 'cities']);
    Route::get('{resource}', [AdministrationController::class, 'index'])->whereIn('resource', ['sources', 'developers', 'developments', 'towers', 'unit-types', 'offers', 'promotions', 'payment-schedules', 'construction-updates', 'turnover-schedules', 'regulatory-documents', 'verification-records']);
    Route::post('{resource}', [AdministrationController::class, 'save'])->whereIn('resource', ['sources', 'developers', 'developments', 'towers', 'unit-types', 'offers', 'payment-schedules', 'promotions', 'construction-updates', 'turnover-schedules'])->middleware(['permission:condo.manage', 'recent-auth']);
    Route::put('{resource}/{id}', [AdministrationController::class, 'save'])->whereIn('resource', ['sources', 'developers', 'developments', 'towers', 'unit-types', 'offers', 'payment-schedules', 'promotions', 'construction-updates', 'turnover-schedules'])->whereUlid('id')->middleware(['permission:condo.manage', 'recent-auth']);
});
