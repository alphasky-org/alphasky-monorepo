<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Media\Facades\RvMedia;
use Alphasky\Media\Models\MediaFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/** Tenant-local media picker, reachable only through the verified hosting owner. */
final class SiteSettingsMedia
{
    public function images(array $input): array
    {
        $page = max(1, (int) ($input['page'] ?? 1));
        $query = MediaFile::query()->where('visibility', 'public')->whereIn('mime_type', [
            'image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/avif', 'image/svg+xml',
        ]);
        $search = trim((string) ($input['search'] ?? ''));
        if ($search !== '') {
            $query->where('name', 'like', '%'.mb_substr($search, 0, 100).'%');
        }
        $files = $query->orderByDesc('id')->simplePaginate(24, ['id', 'name', 'url'], 'page', $page);

        return [
            'images' => $files->getCollection()->map(fn (MediaFile $file) => [
                'name' => $file->name, 'path' => $file->url, 'preview' => RvMedia::getImageUrl($file->url),
            ])->values()->all(),
            'has_more' => $files->hasMorePages(),
        ];
    }

    public function upload(array $input): array
    {
        $id = $input['request_id'] ?? null;
        $file = $input['upload'] ?? null;
        if (!is_string($id) || !Str::isUuid($id) || !is_array($file) || !is_string($file['data'] ?? null)) {
            throw new RuntimeException('invalid_settings_image');
        }
        $key = 'site-settings-image:'.$id;
        $hash = hash('sha256', $file['data']);

        return Cache::lock($key.':lock', 90)->block(5, function () use ($key, $hash, $file) {
            if ($receipt = Cache::get($key)) {
                if (!hash_equals($receipt['hash'], $hash)) {
                    throw new RuntimeException('settings_operation_conflict');
                }
                return ['verified' => true, 'path' => $receipt['path']];
            }
            $path = (new ModuleFormUploads('site-settings'))($file, 'image');
            Cache::put($key, ['hash' => $hash, 'path' => $path], now()->addDay());

            return ['verified' => true, 'path' => $path];
        });
    }
}
