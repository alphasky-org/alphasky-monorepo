<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** Proposals are issued by the authenticated central service and redeemed by their original CMS actor. */
final class CopilotSettings
{
    private const WRITES = ['settings.update', 'backup.create', 'page.create_draft'];

    public function context(User $actor): array
    {
        $context = (new DesignSettings())->inventory();
        $context['groups'] = array_filter($context['groups'], static function (array $group) use ($actor) {
            $permission = $group['read_permission'] ?? $group['permission'] ?? 'superuser';
            return $permission === 'superuser' ? $actor->isSuperUser() : $actor->hasPermission($permission);
        });
        $subjects = $context['actions']['site.inspect']['subjects'] ?? [];
        $context['actions']['site.inspect']['subjects'] = array_values(array_filter($subjects, static function (string $subject) use ($actor) {
            foreach (SiteInspection::permissions($subject) as $permission) {
                if ($permission === 'superuser' ? !$actor->isSuperUser() : !$actor->hasPermission($permission)) return false;
            }
            return true;
        }));
        if (!$actor->hasPermission('backups.create') || (!is_plugin_active('backup') && !$actor->hasPermission('plugins.marketplace'))) {
            unset($context['actions']['backup.create']);
        }
        if (!$actor->hasPermission('pages.create')) {
            unset($context['actions']['page.create_draft']);
        }
        if (isset($context['actions']['module.describe'])) {
            $modules = (new ModuleInspection())->catalog($actor);
            if ($modules) {
                $context['actions']['module.describe']['modules'] = $modules;
            } else {
                unset($context['actions']['module.describe']);
            }
        }
        $context['admin_links'] = AdminScreenCatalog::links();

        return $context;
    }

    private static function writes(array $plan): bool
    {
        return $plan['action'] === 'settings.operation'
            ? !NativeSettingsActions::definition($plan['operation'])['read_only']
            : in_array($plan['action'], self::WRITES, true);
    }

    private function proposals(): Repository
    {
        // Activating a plugin clears Laravel's default cache, including other admins' pending proposals.
        $directory = storage_path('app/private/copilot-settings-proposals');
        File::ensureDirectoryExists($directory, 0700);
        return Cache::build(['driver' => 'file', 'path' => $directory]);
    }

    private function cacheKey(User $actor, string $id): string
    {
        return 'copilot-settings:'.$actor->getKey().':'.$id;
    }

    public function remember(User $actor, array $event): array
    {
        $id = $event['request_id'] ?? '';
        $plan = $event['settings_plan'] ?? null;
        if (!is_string($id) || !Str::isUuid($id) || !is_array($plan)) {
            throw new RuntimeException('invalid_settings_plan');
        }
        (new DesignSettings())->authorizeForAdmin($actor, $plan);
        $write = self::writes($plan);
        $packages = $event['dependency_packages'] ?? [];
        if (!is_array($packages) || (!$write && $packages)) {
            throw new RuntimeException('invalid_settings_plan');
        }
        if ($packages && !$actor->hasPermission('plugins.marketplace')) {
            abort(403);
        }
        $this->proposals()->put($this->cacheKey($actor, $id), ['plan' => $plan, 'packages' => $packages], now()->addMinutes(15));

        return ['type' => 'site_settings_plan', 'request_id' => $id, 'requires_confirmation' => $write,
            'preview' => array_intersect_key($plan, array_flip(['action','operation','parameters','group','values','name','include_media','subject','fields','title','content','module','resource'])),
            'dependencies' => array_column($packages, 'name')];
    }

    public function execute(User $actor, string $id, bool $confirmed, callable $download): array
    {
        $proposal = $this->proposals()->get($this->cacheKey($actor, $id));
        abort_unless(is_array($proposal), 410);
        $service = new DesignSettings();
        $plan = $proposal['plan'];
        $service->authorizeForAdmin($actor, $plan);
        $write = self::writes($plan);
        abort_if($write && !$confirmed, 422);
        if (in_array($plan['action'], ['settings.update','page.create_draft','settings.operation'], true)) {
            $plan['confirmed'] = $confirmed;
        }
        $packages = $proposal['packages'];
        if ($packages && array_diff(array_column($packages, 'name'), get_active_plugins())) {
            abort_unless($actor->hasPermission('plugins.marketplace'), 403);
            (new DesignCatalogInstaller())->install($packages, $download);

            // The next HTTP request boots Laravel with the newly activated service providers.
            return ['reload_providers' => true];
        }

        return $service->applyForAdmin($actor, $id, $plan);
    }
}
