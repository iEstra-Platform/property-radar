<?php

namespace App\Modules\Catalog\Presentation;

use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LookupController
{
    public function __invoke(Request $request, string $resource): JsonResponse
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'id' => ['nullable', 'ulid'], 'level' => ['nullable', Rule::in(['region', 'province', 'city', 'barangay'])], 'cursor' => ['nullable', 'string', 'max:2048']]);
        $private = in_array($resource, ['properties', 'listings', 'users'], true);
        if ($private) {
            abort_unless($request->user()?->hasPermission('catalog.read'), 403);
        }
        $q = match ($resource) {
            'types' => DB::table('property_types')->where('active', true)->select(['public_id', 'name', 'category']),
            'features' => DB::table('property_features')->where('active', true)->select(['public_id', 'name']),
            'sources' => DB::table('property_sources')->where('active', true)->select(['public_id', 'name']),
            'locations' => DB::table('geographic_places as places')
                ->leftJoin('geographic_places as parents', 'parents.public_id', '=', 'places.parent_id')
                ->select(['places.public_id', 'places.name', 'places.level', 'places.psgc_code', 'places.parent_id', 'parents.name as parent_name'])
                ->when(isset($input['level']), fn ($q) => $q->where('places.level', $input['level'])),
            'properties' => DB::table('properties')->whereNull('archived_at')->select(['public_id', 'title as name', 'canonical_reference']),
            'listings' => DB::table('property_listings')->select(['public_id', 'title as name', 'status']),
            'users' => DB::table('users')->where('status', 'active')->whereNotNull('email_verified_at')->select(['public_id', 'name']),
            default => abort(404),
        };
        $column = match ($resource) {
            'properties', 'listings' => 'title',
            'locations' => 'places.name',
            default => 'name',
        };
        if (! empty($input['id'])) {
            $q->where($resource === 'locations' ? 'places.public_id' : 'public_id', $input['id']);
        }
        if (! empty($input['q'])) {
            $q->where($column, 'ilike', '%'.addcslashes($input['q'], '%_\\').'%');
        }

        return ApiResponse::page($q->orderBy($resource === 'locations' ? 'places.public_id' : 'public_id')->cursorPaginate(25), ApiResponse::publicIdentifier(...));
    }
}
