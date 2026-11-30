<?php

use App\Support\Health\ReadinessController;
use App\Support\Http\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ApiResponse::success(['status' => 'ok']))->withoutMiddleware('throttle:api');
Route::get('/ready', ReadinessController::class)->withoutMiddleware('throttle:api');

require __DIR__.'/identity.php';
require __DIR__.'/administration.php';

require __DIR__.'/catalog.php';
require __DIR__.'/condoradar.php';
require __DIR__.'/ingestion.php';
require __DIR__.'/intelligence.php';
require __DIR__.'/billing.php';
require __DIR__.'/marketplace.php';
