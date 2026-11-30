<?php

namespace Tests\Unit;

use App\Support\Http\ApiResponse;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PaginationTest extends TestCase
{
    public function test_cursor_pagination_does_not_require_total(): void
    {
        $page = new CursorPaginator([], 25);
        $body = ApiResponse::page($page)->getData(true);
        $this->assertSame(25, $body['pagination']['per_page']);
        $this->assertNull($body['pagination']['next_cursor']);
        $this->assertArrayNotHasKey('total', $body['pagination']);
    }

    public function test_offset_pagination_exposes_bounded_metadata(): void
    {
        $page = new LengthAwarePaginator([], 0, 25, 1);
        $body = ApiResponse::page($page)->getData(true);
        $this->assertSame(['page' => 1, 'per_page' => 25, 'total' => 0], $body['pagination']);
    }
}
