<?php

namespace App\Modules\CondoRadar\Presentation;

use App\Modules\CondoRadar\Application\PublicDevelopments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final class ProjectMediaController
{
    public function show(string $id): Response
    {
        $media = DB::table('condo_project_media as m')->whereIn('m.development_id', PublicDevelopments::ids())->where('m.public_id', $id)->where('m.status', 'ready')->whereRaw('length(trim(m.reuse_authorization)) > 0')->first(['m.thumbnail_key']);
        abort_unless($media && $media->thumbnail_key, 404);
        $disk = Storage::disk(config('catalog.media_disk'));
        abort_if($disk->size($media->thumbnail_key) > 3 * 1024 * 1024, 404);
        $bytes = $disk->get($media->thumbnail_key);
        abort_unless(is_string($bytes), 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Content-Length' => (string) strlen($bytes), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
