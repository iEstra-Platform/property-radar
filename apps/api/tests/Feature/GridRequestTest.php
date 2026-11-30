<?php

namespace Tests\Feature;

use App\Support\Http\ApiResponse;
use App\Support\Http\GridRequest;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AllowedGridRequest extends GridRequest
{
    public function authorize(): bool
    {
        return true;
    }
}
class DeniedGridRequest extends GridRequest {}
class GridRequestTest extends TestCase
{
    public function test_grid_request_denies_access_by_default(): void
    {
        Route::middleware('api')->get('/api/v1/test-grid', fn (DeniedGridRequest $request) => ApiResponse::success([]));
        $this->getJson('/api/v1/test-grid')->assertForbidden();
    }

    public function test_grid_request_bounds_page_and_size(): void
    {
        Route::middleware('api')->get('/api/v1/test-grid', fn (AllowedGridRequest $request) => ApiResponse::success($request->validated()));
        $this->getJson('/api/v1/test-grid?page=1001&per_page=101')->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['page', 'per_page']]]);
        $this->getJson('/api/v1/test-grid?page=1&per_page=25')->assertOk();
    }
}
