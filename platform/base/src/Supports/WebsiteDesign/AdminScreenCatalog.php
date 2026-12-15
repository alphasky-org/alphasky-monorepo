<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Base\Facades\DashboardMenu;
use Alphasky\Base\Facades\PanelSectionManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Discover links from native, permission-filtered navigation. Never issue requests to the discovered URLs. */
final class AdminScreenCatalog
{
    public static function links(): array
    {
        $actor = request()->user();
        if (!$actor instanceof User) {
            return [];
        }

        $available = [];
        $prefix = trim(BaseHelper::getAdminPrefix(), '/');
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (!$name || !in_array('auth', $route->middleware(), true) || !in_array('GET', $route->methods(), true)
                || ($route->uri() !== $prefix && !str_starts_with($route->uri(), $prefix.'/'))
                || preg_match('/\{[^{}?]+\}/', $route->uri().$route->getDomain())) {
                continue;
            }
            if (!in_array($route->getActionMethod(), [
                'index','getIndex','create','edit','getDashboard','getMedia','getOptions','getCleanup',
                'getCustomCss','getCustomJs','getCustomHtml','getRobotsTxt',
            ], true)) {
                continue;
            }
            $flag = $route->getAction('permission') ?? $name;
            if ($flag && !$actor->hasAnyPermission((array) $flag)) {
                continue;
            }

            $available[$name] = route($name, [], false);
        }

        $destinations = [];
        self::menuDestinations(DashboardMenu::default()->getAll(), $destinations);
        foreach (PanelSectionManager::getAllSections() as $sections) {
            foreach ($sections as $section) {
                foreach ($section->getItems() as $item) {
                    self::addDestination($destinations, $item->getUrl(), $item->getTitle());
                }
            }
        }

        // System panels may be registered only during their own page request.
        foreach ([
            'theme.studio.classic.index'=>'packages/shortcode::shortcode.slider_classic',
            'theme.studio.wowy-hero.index'=>'packages/shortcode::shortcode.slider_hero',
            'system.index'=>'core/base::layouts.platform_admin','system.info'=>'core/base::system.info.title',
            'users.index'=>'core/acl::users.users','roles.index'=>'core/acl::permissions.roles',
            'system.cache'=>'core/base::cache.cache_management','system.cronjob'=>'core/setting::setting.cronjob.title',
            'system.security'=>'core/setting::setting.security.title','languages.index'=>'plugins/language::language.name',
            'settings.language'=>'plugins/language::language.settings',
            'backups.index'=>'plugins/backup::backup.name','plugins.new'=>'packages/plugin-management::plugin.add_new_plugin',
        ] as $name => $label) {
            if (isset($available[$name])) {
                $destinations[$available[$name]] ??= trans($label);
            }
        }

        $links = [];
        foreach ($available as $name => $url) {
            if (!isset($destinations[$url])) {
                continue;
            }
            $label = self::label($destinations[$url], $name);
            $links['screen.'.$name] = compact('label', 'url');
            if (str_ends_with($name, '.index')) {
                $create = substr($name, 0, -6).'.create';
                if (isset($available[$create])) {
                    $links['screen.'.$create] = ['label'=>trans('core/base::forms.create').' — '.$label, 'url'=>$available[$create]];
                }
            }
        }

        ksort($links);

        return $links;
    }

    private static function menuDestinations(iterable $items, array &$destinations): void
    {
        foreach ($items as $item) {
            self::addDestination($destinations, $item['url'] ?? '', trans($item['name'] ?? ''));
            self::menuDestinations($item['children'] ?? [], $destinations);
        }
    }

    private static function addDestination(array &$destinations, string $url, string $label): void
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if (!$parts || !str_starts_with($path, '/') || str_starts_with($path, '//') || isset($parts['query'])
            || isset($parts['fragment']) || (isset($parts['host']) && strcasecmp($parts['host'], request()->getHost()) !== 0)
            || isset($parts['user']) || isset($parts['pass'])) {
            return;
        }

        $destinations[$path] = $label;
    }

    private static function label(string $label, string $name): string
    {
        if (str_contains($label, '::') || trim($label) === '') {
            $label = Str::headline(explode('.', $name)[0]);
        }

        return mb_substr(trim(strip_tags($label)), 0, 120);
    }
}
