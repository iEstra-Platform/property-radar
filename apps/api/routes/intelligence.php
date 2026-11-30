<?php

use App\Modules\Intelligence\Presentation\IntelligenceController;
use Illuminate\Support\Facades\Route;

Route::prefix('intelligence')->group(function () {
    Route::post('calculators/{kind}', [IntelligenceController::class, 'calculate'])->whereIn('kind', ['mortgage', 'equity', 'acquisition', 'rental'])->middleware('throttle:intelligence');
    Route::get('listings/{id}/history', [IntelligenceController::class, 'history'])->whereUlid('id');
    Route::get('comparables', [IntelligenceController::class, 'comparables']);
    Route::get('market', [IntelligenceController::class, 'market']);
    Route::get('scores', [IntelligenceController::class, 'score']);
    Route::middleware(['auth:sanctum', 'identity.session', 'verified'])->group(function () {
        Route::post('assistant/search', [IntelligenceController::class, 'assistant'])->middleware(['throttle:intelligence', 'entitled-api']);
        Route::get('saved-searches', [IntelligenceController::class, 'savedSearches']);
        Route::post('saved-searches', [IntelligenceController::class, 'saveSearch'])->middleware('throttle:security');
        Route::delete('saved-searches/{id}', [IntelligenceController::class, 'deleteSavedSearch'])->whereUlid('id')->middleware('throttle:security');
    });
});
