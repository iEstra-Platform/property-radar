<?php

namespace App\Modules\Administration\Presentation;

use App\Modules\Catalog\Application\BulkActions;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CatalogBulkController
{
    public function store(Request $request, BulkActions $actions): JsonResponse
    {
        $data = $request->validate(['listing_ids' => ['required', 'array', 'min:1', 'max:'.config('catalog.bulk_limit')], 'listing_ids.*' => ['ulid', 'distinct'], 'status' => ['required', Rule::in(array_keys(config('catalog.transitions')))], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'idempotency_key' => ['required', 'uuid']]);
        $id = $actions->submit($request->user(), $data['listing_ids'], $data['status'], $data['reason'], $data['idempotency_key']);

        return ApiResponse::success(['id' => $id, 'message' => 'Bulk action queued.'], 202);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return ApiResponse::success(DB::table('catalog_bulk_batches')->where('public_id', $id)->where('actor_id', $request->user()->id)->firstOrFail(['public_id as id', 'target_status', 'status', 'processed_count', 'created_at', 'completed_at']));
    }
}
