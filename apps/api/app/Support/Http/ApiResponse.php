<?php

namespace App\Support\Http;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

final class ApiResponse
{
    public static function publicIdentifier(object $row): object
    {
        $row->id = $row->public_id;
        unset($row->public_id);

        return $row;
    }

    public static function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'meta' => self::meta()], $status);
    }

    /** @param array<string, list<string>> $details */
    public static function error(string $code, string $message, int $status, array $details = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message, 'details' => (object) $details], 'meta' => self::meta()], $status);
    }

    /** @param CursorPaginator<int, mixed>|LengthAwarePaginator<int, mixed> $page */
    public static function page(CursorPaginator|LengthAwarePaginator $page, ?callable $transform = null): JsonResponse
    {
        $pagination = $page instanceof CursorPaginator ? ['next_cursor' => $page->nextCursor()?->encode(), 'previous_cursor' => $page->previousCursor()?->encode(), 'per_page' => $page->perPage()] : ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];

        return response()->json(['data' => $transform ? array_map($transform, $page->items()) : $page->items(), 'meta' => self::meta(), 'pagination' => $pagination]);
    }

    /** @return array{request_id: string} */
    private static function meta(): array
    {
        return ['request_id' => (string) request()->attributes->get('request_id')];
    }
}
