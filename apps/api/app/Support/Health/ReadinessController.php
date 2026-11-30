<?php

namespace App\Support\Health;

use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class ReadinessController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            Redis::connection()->ping();

            return ApiResponse::success(['status' => 'ok']);
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('service_unavailable', 'Service temporarily unavailable.', 503);
        }
    }
}
