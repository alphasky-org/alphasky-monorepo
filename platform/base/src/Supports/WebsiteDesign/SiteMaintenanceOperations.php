<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Backup\Http\Controllers\BackupController;
use Alphasky\Backup\Supports\Backup;
use Alphasky\Base\Http\Controllers\CacheManagementController;
use Alphasky\Base\Http\Controllers\SecuritySettingController;
use Alphasky\Base\Http\Requests\ClearCacheRequest;
use Alphasky\Base\Services\CleanDatabaseService;
use Alphasky\Base\Services\ClearCacheService;
use Alphasky\PluginManagement\Services\AlphaskyMonorepoUpdater;
use RuntimeException;

final class SiteMaintenanceOperations
{
    public static function definitions(): array
    {
        $general = ['group'=>'general', 'parameters'=>[], 'read_only'=>true];
        $archive = ['parameters'=>['folder'=>['type'=>'select', 'required'=>true, 'source'=>'backups']]];
        $cacheTypes = ['clear_cms_cache','refresh_compiled_views','clear_config_cache','clear_route_cache','clear_log','optimize','clear_optimize'];
        $operations = [
            'system.cronjob'=>['label'=>'Check last scheduler run'] + $general,
            'system.security'=>['label'=>'Check session and security settings'] + $general,
            'backups.create'=>['label'=>'Create a database backup', 'read_only'=>false, 'parameters'=>[
                'name'=>['type'=>'text', 'required'=>true], 'include_media'=>['type'=>'toggle','required'=>true],
            ]] + $general,
            'backups.index'=>['label'=>'List available backups'] + $general,
            'backups.download.database'=>['label'=>'Download database backup'] + $archive + $general,
            'backups.download.uploads.folder'=>['label'=>'Download uploaded media backup'] + $archive + $general,
            'backups.restore'=>['label'=>'Restore database and uploaded media from backup', 'read_only'=>false] + $archive + $general,
            'backups.destroy'=>['label'=>'Delete selected backup', 'read_only'=>false] + $archive + $general,
            'plugins.alphasky-monorepo.update'=>['label'=>'Check and update the shared AlphaSky package', 'read_only'=>false] + $general,
            'system.cache.clear'=>['group'=>'cache', 'label'=>'Run cache maintenance', 'read_only'=>false,
                'parameters'=>['type'=>['type'=>'select', 'required'=>true, 'choices'=>NativeSettingsActions::choices($cacheTypes)]]],
        ];
        if (config('core.base.general.enabled_cleanup_database', false)) {
            $operations['system.cleanup.process'] = ['group'=>'cache', 'label'=>'Permanently clear records in selected tables', 'read_only'=>false,
                'parameters'=>['tables_to_clear'=>['type'=>'list', 'required'=>true]]];
        }

        return $operations;
    }

    public static function backupChoices(): array
    {
        $items = [];
        foreach (array_reverse(app(Backup::class)->getBackupList(), true) as $key => $item) {
            if (is_string($key) && preg_match('/^\d{4}(?:-\d{2}){5}$/D', $key)) {
                $items[] = ['value'=>$key, 'label'=>trim(strip_tags((string) ($item['name'] ?? ''))).' ('.$key.')'];
            }
        }

        return $items;
    }

    public static function run(string $operation, array $parameters, User $actor): array
    {
        if ($operation === 'system.cronjob') {
            $lastRun = setting('cronjob_last_run_at');
            return ['last_run_at'=>$lastRun ? \Illuminate\Support\Carbon::parse($lastRun)->toIso8601String() : null];
        }
        if ($operation === 'system.security') {
            $view = app(SecuritySettingController::class)->index()->getData();
            return ['security_checks'=>array_map(static fn (array $check) => (bool)$check['is_correct'], $view['settings'])];
        }
        if ($operation === 'system.cache.clear') {
            $request = ClearCacheRequest::create('/', 'POST', ['type'=>$parameters['type']]);
            $result = app(CacheManagementController::class)->destroy($request, app(ClearCacheService::class));
            if ($result->isError()) throw new RuntimeException('cache_maintenance_failed');

            return ['cache_action'=>$parameters['type']];
        }
        if ($operation === 'system.cleanup.process') {
            $tables = $parameters['tables_to_clear'];
            if (!config('core.base.general.enabled_cleanup_database', false) || !$actor->isSuperUser()
                || !$tables || count($tables) !== count(array_unique($tables, SORT_REGULAR))
                || array_filter($tables, static fn ($table) => !is_string($table) || !preg_match('/^[A-Za-z0-9_]+$/D', $table))) {
                throw new RuntimeException('invalid_cleanup_tables');
            }
            app(CleanDatabaseService::class)->clearSelected($tables);

            return ['cleared_tables'=>array_values($tables)];
        }
        if ($operation === 'plugins.alphasky-monorepo.update') {
            $result = app(AlphaskyMonorepoUpdater::class)->checkAndUpdate();
            if (empty($result['updated']) && ($result['reason'] ?? '') !== 'already_latest') {
                throw new RuntimeException('package_update_unavailable');
            }

            return ['updated'=>(bool)$result['updated'], 'version'=>$result['current_version'] ?? $result['local_version']];
        }
        if ($operation === 'backups.create') {
            $result = (new DesignSettings())->createBackup(['name'=>$parameters['name'], 'include_media'=>(bool)$parameters['include_media']]);
            return ['backup_id'=>$result['backup_id'], 'scope'=>$result['scope']];
        }
        if ($operation === 'backups.index') {
            return ['backups'=>array_column(self::backupChoices(), 'value')];
        }

        $backup = app(Backup::class);
        $folder = $parameters['folder'] ?? '';
        if (!is_string($folder) || !preg_match('/^\d{4}(?:-\d{2}){5}$/D', $folder)
            || !array_key_exists($folder, $backup->getBackupList()) || !is_dir($backup->getBackupPath($folder))
            || is_link($backup->getBackupPath($folder))) {
            throw new RuntimeException('unknown_site_backup');
        }
        if ($operation === 'backups.destroy') {
            $result = app(BackupController::class)->destroy($folder);
            if ($result->isError() || is_dir($backup->getBackupPath($folder))) throw new RuntimeException('backup_delete_failed');
            return ['deleted'=>$folder];
        }
        if ($operation === 'backups.restore') {
            return CheckedBackupRestore::run($backup,$folder,function () use ($backup,$folder) {
                // Native backup IDs use wall time with one-second resolution.
                if (array_key_exists(now()->format('Y-m-d-H-i-s'),$backup->getBackupList())) usleep(1050000);
                if (array_key_exists(now()->format('Y-m-d-H-i-s'),$backup->getBackupList())) throw new RuntimeException('backup_creation_busy');
                return (new DesignSettings())->createBackup(['name'=>'Recovery before '.$folder,'include_media'=>false])['backup_id'];
            });
        }
        $available = match ($operation) {
            'backups.download.database'=>$backup->isDatabaseBackupAvailable($folder),
            'backups.download.uploads.folder'=>$backup->isStorageBackupAvailable($folder),
            default=>false,
        };
        if (!$available) throw new RuntimeException('backup_archive_missing');

        return ['download_url'=>route($operation, ['folder'=>$folder], false)];
    }
}
