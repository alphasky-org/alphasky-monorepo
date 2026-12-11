<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Backup\Supports\Backup;
use Alphasky\Base\Supports\Helper;
use Alphasky\Media\Facades\RvMedia;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

final class CheckedBackupRestore
{
    public static function run(Backup $backup, string $key, Closure $createRecovery): array
    {
        if (DB::getConfig('driver') !== 'mysql') {
            throw new RuntimeException('backup_restore_driver_unsupported');
        }
        $database = $backup->getBackupDatabasePath($key);
        self::inspect($database, 'database-'.$key.'.sql');
        $archive = $backup->getBackupStoragePath($key);
        $hasMedia = is_file($archive);
        if ($hasMedia) {
            self::inspect($archive);
        }
        $scratch = storage_path('app/private/restore-'.Str::uuid());
        File::ensureDirectoryExists($scratch, 0700);
        $current = $staged = $previous = null;
        try {
            if ($hasMedia) {
                $current = realpath(RvMedia::getUploadPath()) ?: realpath((string) config('filesystems.disks.public.root'));
                $storageApp = realpath(storage_path('app'));
                $public = realpath(public_path());
                $safeRoot = $current && $storageApp && ($current === $storageApp.'/public'
                    || str_starts_with($current, $storageApp.'/public/')
                    || ($public && str_starts_with($current, $public.'/')));
                if (! $safeRoot || stat($current)['dev'] !== stat($scratch)['dev']) {
                    throw new RuntimeException('backup_media_root_unsupported');
                }
                $staged = $scratch.'/incoming';
                // Keep previous media outside both public access and the temporary directory's cleanup.
                $previous = storage_path('app/private/previous-media-'.Str::uuid());
                File::ensureDirectoryExists($staged, 0700);
                self::extract($archive, $staged);
                foreach (['.htaccess', '.gitignore'] as $file) {
                    if (is_file($current.'/'.$file) && ! is_file($staged.'/'.$file) && ! File::copy($current.'/'.$file, $staged.'/'.$file)) {
                        throw new RuntimeException('backup_restore_failed');
                    }
                }
                chmod($staged, fileperms($current) & 0777);
            }
            // MySQL DDL is not transactional. Keep a verified recovery archive before importing.
            $recovery = $createRecovery();
            try {
                if (! $backup->restoreDatabase($database, $scratch)) {
                    throw new RuntimeException('backup_database_import_failed');
                }
                if ($staged) {
                    if (! rename($current, $previous)) {
                        throw new RuntimeException('backup_media_swap_failed');
                    }
                    if (! rename($staged, $current)) {
                        throw new RuntimeException('backup_media_swap_failed');
                    }
                }
            } catch (Throwable $error) {
                if ($previous && is_dir($previous) && ! is_dir($current) && ! rename($previous, $current)) {
                    throw new RuntimeException('backup_restore_requires_recovery', 0, $error);
                }
                $recoveryFile = $backup->getBackupDatabasePath($recovery);
                if (! $backup->restoreDatabase($recoveryFile, $scratch)) {
                    throw new RuntimeException('backup_restore_requires_recovery', 0, $error);
                }
                throw new RuntimeException('backup_restore_failed', 0, $error);
            }
            setting()->forceSet('media_random_hash', md5((string) microtime(true)))->save();
            Helper::clearCache();
            do_action(BACKUP_ACTION_AFTER_RESTORE, BACKUP_MODULE_SCREEN_NAME, request());
            if ($previous && is_dir($previous)) {
                File::deleteDirectory($previous);
            }

            return ['restored' => $key, 'recovery_backup' => $recovery];
        } finally {
            File::deleteDirectory($scratch);
            if ($staged && is_dir($staged)) {
                File::deleteDirectory($staged);
            }
        }
    }

    private static function inspect(string $archive, ?string $sql = null): void
    {
        if (! is_file($archive) || is_link($archive)) {
            throw new RuntimeException('backup_archive_missing');
        }
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('backup_archive_invalid');
        }
        try {
            if ($sql !== null && ($zip->numFiles !== 1 || $zip->getNameIndex(0) !== $sql || ($zip->statIndex(0)['size'] ?? 0) < 1024)) {
                throw new RuntimeException('backup_archive_invalid');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (! is_string($name) || $name === '' || str_starts_with($name, '/') || str_contains($name, '\\') || preg_match('~(^|/)(?:\.{1,2}|[A-Za-z]:)(?:/|$)|[[:cntrl:]]~', $name)) {
                    throw new RuntimeException('backup_archive_invalid');
                }
                if (! $zip->getExternalAttributesIndex($i, $os, $mode)) {
                    throw new RuntimeException('backup_archive_invalid');
                }
                if ($os === ZipArchive::OPSYS_UNIX && ! in_array(($mode >> 16) & 0170000, [0, 0040000, 0100000], true)) {
                    throw new RuntimeException('backup_archive_invalid');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private static function extract(string $archive, string $destination): void
    {
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('backup_archive_invalid');
        }
        try {
            if (! $zip->extractTo($destination)) {
                throw new RuntimeException('backup_restore_failed');
            }
        } finally {
            $zip->close();
        }
    }
}
