<?php

namespace App\Modules\CondoRadar\Infrastructure;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class ProcessCondoProjectMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(public string $media) {}

    public function handle(): void
    {
        $row = DB::table('condo_project_media')->where('public_id', $this->media)->firstOrFail();
        if ($row->status !== 'pending') {
            return;
        }
        $disk = Storage::disk(config('catalog.media_disk'));
        if ($disk->size($row->object_key) > config('catalog.media_max_kb') * 1024) {
            throw new RuntimeException('Unsupported image size.');
        }
        $content = $disk->get($row->object_key);
        if (! is_string($content)) {
            throw new RuntimeException('Image is unavailable.');
        }
        $size = getimagesizefromstring($content);
        if (! $size || max($size[0], $size[1]) > config('catalog.media_max_dimension')) {
            throw new RuntimeException('Unsupported image dimensions.');
        }
        $source = imagecreatefromstring($content);
        if (! $source) {
            throw new RuntimeException('Unsupported image.');
        }
        $keys = [];
        foreach (['thumbnail_key' => 640] as $field => $bound) {
            $scale = min(1, $bound / max($size[0], $size[1]));
            $width = max(1, (int) round($size[0] * $scale));
            $height = max(1, (int) round($size[1] * $scale));
            $image = imagecreatetruecolor($width, $height);
            if (! $image) {
                throw new RuntimeException('Unable to prepare image.');
            }
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
            ob_start();
            imagejpeg($image, null, 82);
            $bytes = ob_get_clean();
            $key = 'condo/'.$row->public_id.'/'.$field.'.jpg';
            if (! is_string($bytes) || ! $disk->put($key, $bytes, ['visibility' => 'private'])) {
                throw new RuntimeException('Unable to store image.');
            }
            $keys[$field] = $key;
            imagedestroy($image);
        }
        imagedestroy($source);
        DB::table('condo_project_media')->where('id', $row->id)->where('status', 'pending')->update($keys + ['status' => 'ready', 'updated_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('condo_project_media')->where('public_id', $this->media)->where('status', 'pending')->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
