<?php

namespace Tests\Feature;

use App\Modules\Identity\Infrastructure\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_postgis_and_identity_conventions(): void
    {
        $this->assertNotEmpty(DB::selectOne('SELECT PostGIS_Version() AS version')->version);
        $user = User::factory()->create();
        $this->assertIsInt($user->id);
        $this->assertTrue(Str::isUlid($user->public_id));
        $this->assertSame($user->public_id, $user->getRouteKey());
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('id', $user->toArray());
    }
}
