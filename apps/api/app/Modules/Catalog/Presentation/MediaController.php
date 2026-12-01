<?php

namespace App\Modules\Catalog\Presentation;

use App\Modules\Catalog\Application\CatalogAccess;
use App\Modules\Catalog\Infrastructure\ProcessPropertyMedia;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\PropertyRadar\Application\DiscoveryQuery;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\Response;

final class MediaController
{
    public function __construct(private SecurityAudit $audit, private DiscoveryQuery $discovery) {}

    public function upload(Request $request, string $id): JsonResponse
    {
        CatalogAccess::authorize($request->user(), 'catalog.manage');
        $data = $request->validate(['image' => ['required', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(config('catalog.media_max_kb'))->dimensions(Rule::dimensions()->maxWidth(config('catalog.media_max_dimension'))->maxHeight(config('catalog.media_max_dimension')))], 'alt' => ['required', 'string', 'max:180'], 'reuse_authorization' => ['required', 'string', 'min:10', 'max:2000'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $public = strtolower((string) Str::ulid());
        DB::transaction(function () use ($request, $id, $data, $public) {
            $property = DB::table('properties')->where('public_id', $id)->whereNull('archived_at')->lockForUpdate()->firstOrFail();
            abort_if(DB::table('property_media')->where('property_id', $property->id)->where('status', '<>', 'removed')->count() >= 50, 422, 'A property can have at most 50 active images.');
            $key = $data['image']->storeAs('catalog/'.$public, 'original', config('catalog.media_disk'));
            abort_unless(is_string($key), 503);
            DB::table('property_media')->insert(['public_id' => $public, 'property_id' => $property->id, 'original_key' => $key, 'alt' => $data['alt'], 'reuse_authorization' => $data['reuse_authorization']]);
            $this->audit->record($request->user(), 'catalog.media_uploaded', 'property_media', $public, [], [], $data['reason']);
            ProcessPropertyMedia::dispatch($public)->afterCommit();
        });

        return ApiResponse::success(['id' => $public, 'message' => 'Image queued for processing.'], 202);
    }

    public function remove(Request $request, string $id): JsonResponse
    {
        CatalogAccess::authorize($request->user(), 'catalog.manage');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        DB::transaction(function () use ($request, $id, $data) {
            $row = DB::table('property_media')->where('public_id', $id)->lockForUpdate()->firstOrFail();
            DB::table('property_media')->where('id', $row->id)->update(['status' => 'removed', 'updated_at' => now()]);
            $this->audit->record($request->user(), 'catalog.media_removed', 'property_media', $id, [], [], $data['reason']);
        });

        return ApiResponse::success(['message' => 'Image removed from publication.']);
    }

    public function image(Request $request, string $id, string $size): Response
    {
        abort_unless(in_array($size, ['thumb', 'display'], true), 404);
        $media = DB::table('property_media')->where('public_id', $id)->where('status', 'ready')->firstOrFail();
        if (! $request->is('api/v1/admin/*')) {
            abort_if(trim($media->reuse_authorization) === '', 404);
            abort_unless($this->discovery->published()->where('p.id', $media->property_id)->exists(), 404);
        }
        $key = $size === 'thumb' ? $media->thumbnail_key : $media->display_key;
        abort_unless($key, 404);
        $disk = Storage::disk(config('catalog.media_disk'));
        abort_if($disk->size($key) > 3 * 1024 * 1024, 404);
        $bytes = $disk->get($key);
        abort_unless(is_string($bytes), 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Content-Length' => (string) strlen($bytes), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
