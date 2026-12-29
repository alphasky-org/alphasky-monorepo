<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** Issuance is confined to the authenticated hosting broker's tenant process. */
final class DashboardEntry
{
    public const TTL = 45;

    private static function owner(): User
    {
        $id = (int) config('core.base.general.copilot.user_id');
        $user = $id > 0 ? User::query()->find($id) : null;
        if (! $user || ! $user->activated || ! $user->isSuperUser()) {
            throw new RuntimeException('website_unavailable');
        }

        return $user;
    }

    public static function destination(array $widgets, string $key, string $dashboard): string
    {
        $base = rtrim($dashboard, '/');
        if ($key === 'dashboard.index') {
            return $dashboard;
        }

        foreach ($widgets as $widget) {
            if ($widget['key'] !== $key) continue;
            $url = $widget['url'] ?? '';
            if ($widget['kind'] === 'widget') return $base;
            if (is_string($url) && str_starts_with($url, $base.'/')
                && preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*/?$~D', substr($url, strlen($base)+1))) {
                return $url;
            }
        }
        throw new RuntimeException('website_unavailable');
    }

    private static function binding(User $owner): string
    {
        return hash('sha256', json_encode([config('app.url'), $owner->getKey(), $owner->email,
            $owner->getAuthPassword(), config('core.base.general.website_design.activation_token')], JSON_THROW_ON_ERROR));
    }

    public static function issue(string $key): array
    {
        if (PHP_SAPI !== 'cli' || !app()->runningInConsole()) throw new RuntimeException('website_unavailable');
        $owner = self::owner();
        $origin = rtrim(config('app.url'), '/');
        $url = route('access.dashboard-entry');
        $dashboard = route('dashboard.index');
        if (!str_starts_with($origin,'https://') || !str_starts_with($url,$origin.'/')
            || !str_starts_with($dashboard,$origin.'/')) throw new RuntimeException('website_unavailable');
        $widgets = $key === 'dashboard.index' ? [] : (new SiteDashboard())->widgets();
        $target = self::destination($widgets, $key, $dashboard);
        $ticket = bin2hex(random_bytes(32));
        $id = 'dashboard-entry:'.hash('sha256', $ticket);
        if (!Cache::store('file')->put($id, [self::binding($owner), $target, time()+self::TTL], self::TTL)) {
            throw new RuntimeException('control_panel_unavailable');
        }

        return ['entry_url'=>$url.'#'.$ticket];
    }

    public static function consume(string $ticket): array
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $ticket), 403);
        $id = 'dashboard-entry:'.hash('sha256', $ticket);
        $cache = Cache::store('file');
        $data = $cache->get($id);
        abort_unless(is_array($data) && $data[2] > time() && $cache->add($id.':used', 1, self::TTL), 403);
        $cache->forget($id);
        $owner = self::owner();
        abort_unless(hash_equals($data[0], self::binding($owner)), 403);

        return [$owner, $data[1]];
    }
}
