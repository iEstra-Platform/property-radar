<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_health_envelope_and_generated_request_identifier(): void
    {
        $response = $this->getJson('/api/v1/health', ['X-Request-ID' => 'untrusted']);
        $response->assertOk()->assertJsonPath('data.status', 'ok')->assertHeader('X-Request-ID');
        $this->assertSame($response->headers->get('X-Request-ID'), $response->json('meta.request_id'));
        $this->assertNotSame('untrusted', $response->json('meta.request_id'));
    }

    public function test_not_found_has_safe_error_envelope(): void
    {
        $this->getJson('/api/v1/missing')->assertNotFound()->assertJsonPath('error.code', 'http_error')->assertJsonStructure(['meta' => ['request_id']]);
    }

    public function test_exception_does_not_leak_details(): void
    {
        Route::middleware('api')->get('/api/v1/test-error', fn () => throw new RuntimeException('secret detail'));
        $this->getJson('/api/v1/test-error')->assertStatus(500)->assertJsonMissing(['message' => 'secret detail'])->assertJsonPath('error.message', 'Service temporarily unavailable.');
    }

    public function test_validation_envelope(): void
    {
        Route::middleware('api')->post('/api/v1/test-validation', function () {
            request()->validate(['name' => ['required']]);
        });
        $this->postJson('/api/v1/test-validation')->assertUnprocessable()->assertJsonPath('error.code', 'validation_error')->assertJsonStructure(['error' => ['details' => ['name']]]);
    }

    public function test_readiness_checks_dependencies(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andReturn([]);
        Redis::shouldReceive('connection->ping')->once()->andReturn(true);
        $this->getJson('/api/v1/ready')->assertOk();
    }

    public function test_readiness_fails_without_exposing_dependency_errors(): void
    {
        DB::shouldReceive('select')->once()->andThrow(new RuntimeException('database credential'));
        $this->getJson('/api/v1/ready')->assertStatus(503)->assertJsonPath('error.code', 'service_unavailable');
    }

    public function test_authentication_is_required(): void
    {
        Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/test-protected', fn () => 'private');
        $this->getJson('/api/v1/test-protected')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_horizon_dashboard_fails_closed_even_locally(): void
    {
        $this->get('/horizon')->assertForbidden();
    }

    public function test_throttle_preserves_safe_envelope_and_retry_headers(): void
    {
        Route::middleware('api')->get('/api/v1/test-throttle', fn () => 'ok');
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/v1/test-throttle')->assertOk();
        }
        $this->getJson('/api/v1/test-throttle')->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('error.code', 'http_error');
    }

    public function test_liveness_does_not_depend_on_the_rate_limiter_cache(): void
    {
        RateLimiter::shouldReceive('limiter')->never();
        $this->getJson('/api/v1/health')->assertOk();
    }

    public function test_readiness_handles_redis_failure(): void
    {
        DB::shouldReceive('select')->once()->with('SELECT 1')->andReturn([]);
        Redis::shouldReceive('connection->ping')->once()->andThrow(new RuntimeException('Redis unavailable'));
        $this->getJson('/api/v1/ready')->assertStatus(503);
    }
}
