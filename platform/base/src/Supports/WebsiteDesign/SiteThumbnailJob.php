<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Media\Facades\RvMedia;
use Alphasky\Media\Models\MediaFile;
use Illuminate\Cache\Repository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/** Bounded native thumbnail work. The tenant scheduler continues after the mobile request ends. */
final class SiteThumbnailJob
{
    private static function store(): Repository
    {
        return Cache::build(['driver' => 'file', 'path' => storage_path('app/private/site-thumbnail-job')]);
    }

    public static function status(User $actor): array
    {
        $job = self::store()->get('latest');

        return $job && (string) $job['actor'] === (string) $actor->getKey() ? Arr::only($job, ['job_id', 'status', 'total', 'processed', 'generated', 'skipped', 'failed']) : ['status' => 'idle'];
    }

    public static function start(string $requestId, User $actor): array
    {
        $store = self::store();

        return $store->lock('run', 600)->block(5, function () use ($store, $requestId, $actor) {
            $job = $store->get('latest');
            if (($job['status'] ?? null) === 'in_progress' && (string) $job['actor'] !== (string) $actor->getKey()) {
                throw new RuntimeException('thumbnail_job_busy');
            }
            if (! $job || ($job['status'] !== 'in_progress' && $job['job_id'] !== $requestId)) {
                $last = MediaFile::query()->max('id');
                $job = ['actor' => $actor->getKey(), 'job_id' => $requestId, 'status' => 'in_progress', 'last' => $last, 'cursor' => null, 'in_flight' => null,
                    'total' => $last !== null ? MediaFile::query()->where('id', '<=', $last)->count() : 0,
                    'processed' => 0, 'generated' => 0, 'skipped' => 0, 'failed' => 0];
                $store->forever('latest', $job);
            }
            self::batch($store, $job);

            return self::status($actor);
        });
    }

    public static function resume(): void
    {
        $store = self::store();
        if (($store->get('latest')['status'] ?? null) !== 'in_progress') {
            return;
        }
        $store->lock('run', 600)->get(function () use ($store) {
            $job = $store->get('latest');
            if (! $job || $job['status'] !== 'in_progress') {
                return;
            }
            $actor = User::query()->whereHas('activations', fn ($q) => $q->where('completed', true))->find($job['actor']);
            if (! $actor || ! $actor->hasPermission('settings.media')) {
                $job['status'] = 'cancelled';
                $store->forever('latest', $job);

                return;
            }
            (new DesignSettings)->asDashboardUser($actor, fn () => self::batch($store, $job));
        });
    }

    private static function batch(Repository $store, array $job): void
    {
        if ($job['status'] !== 'in_progress') {
            return;
        }
        if ($job['in_flight'] !== null) {
            // The process stopped while writing this image. Do not apply a watermark twice.
            $job['cursor'] = $job['in_flight'];
            $job['in_flight'] = null;
            $job['failed']++;
            $job['processed']++;
            $store->forever('latest', $job);
        }
        if ($job['last'] !== null) {
            $rows = MediaFile::query()->select(['id', 'url', 'mime_type', 'folder_id'])->where('id', '<=', $job['last'])
                ->when($job['cursor'] !== null, fn ($query) => $query->where('id', '>', $job['cursor']))->orderBy('id')->limit(12)->get();
            $start = microtime(true);
            foreach ($rows as $file) {
                $job['in_flight'] = $file->getKey();
                $store->forever('latest', $job);
                try {
                    RvMedia::generateThumbnails($file) ? $job['generated']++ : $job['skipped']++;
                } catch (Throwable $e) {
                    BaseHelper::logError($e);
                    $job['failed']++;
                }
                $job['processed']++;
                $job['cursor'] = $file->getKey();
                $job['in_flight'] = null;
                $store->forever('latest', $job);
                if (microtime(true) - $start > 3) {
                    break;
                }
            }
        }
        if ($job['last'] === null || ! MediaFile::query()->where('id', '<=', $job['last'])->when($job['cursor'] !== null, fn ($q) => $q->where('id', '>', $job['cursor']))->exists()) {
            $job['status'] = $job['failed'] ? 'completed_with_errors' : 'completed';
            $store->forever('latest', $job);
        }
    }
}
