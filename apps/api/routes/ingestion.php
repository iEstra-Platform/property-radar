<?php

use App\Modules\Ingestion\Presentation\AdministrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/ingestion')->middleware(['auth:sanctum', 'identity.session', 'verified', 'administrator'])->group(function () {
    Route::get('{resource}', [AdministrationController::class, 'index'])->whereIn('resource', ['sources', 'schedules', 'runs', 'failed-jobs', 'raw-records', 'extraction-review', 'duplicates', 'conflicts', 'verification-queue', 'ai-usage', 'ai-budgets', 'source-health'])->middleware('permission:ingestion.read');
    Route::get('raw-records/{id}', [AdministrationController::class, 'rawRecord'])->whereUlid('id')->middleware('permission:ingestion.read');
    Route::post('sources', [AdministrationController::class, 'storeSource'])->middleware(['permission:ingestion.manage', 'recent-auth']);
    Route::put('sources/{id}', [AdministrationController::class, 'updateSource'])->whereUlid('id')->middleware(['permission:ingestion.manage', 'recent-auth']);
    Route::post('sources/{id}/permission-review', [AdministrationController::class, 'reviewPermission'])->whereUlid('id')->middleware(['permission:ingestion.verify', 'recent-auth']);
    Route::post('sources/{id}/enabled', [AdministrationController::class, 'setEnabled'])->whereUlid('id')->middleware(['permission:ingestion.manage', 'recent-auth']);
    Route::post('sources/{id}/runs', [AdministrationController::class, 'startRun'])->whereUlid('id')->middleware(['permission:ingestion.manage', 'recent-auth']);
    Route::post('runs/{id}/retry', [AdministrationController::class, 'retryRun'])->whereUlid('id')->middleware(['permission:ingestion.manage', 'recent-auth']);
    Route::post('candidates/{id}/review', [AdministrationController::class, 'reviewCandidate'])->whereUlid('id')->middleware(['permission:ingestion.verify', 'recent-auth']);
    Route::post('duplicates/{id}/review', [AdministrationController::class, 'reviewDuplicate'])->whereUlid('id')->middleware(['permission:ingestion.verify', 'recent-auth']);
    Route::post('conflicts/{id}/review', [AdministrationController::class, 'reviewConflict'])->whereUlid('id')->middleware(['permission:ingestion.verify', 'recent-auth']);
    Route::post('ai-budgets', [AdministrationController::class, 'storeBudget'])->middleware(['permission:ingestion.manage', 'recent-auth']);
});
