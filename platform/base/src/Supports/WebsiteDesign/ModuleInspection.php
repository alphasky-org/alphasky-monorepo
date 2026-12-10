<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Table\Abstracts\TableAbstract;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;

final class ModuleInspection
{
    private function resources(): iterable
    {
        foreach ((new SiteModules())->catalog(false)['modules'] as $module) {
            foreach ($module['sections'] as $section) {
                $prefix = 'Alphasky\\'.ucfirst($module['module']).'\\';
                $resource = ucfirst($section['key']);
                $table = $prefix.'Tables\\'.$resource.'Table';
                $route = Route::getRoutes()->getByAction($prefix.'Http\\Controllers\\'.$resource.'Controller@index');
                if (!$route || !in_array('auth', $route->middleware(), true) || !in_array('GET', $route->methods(), true)
                    || !str_starts_with($route->uri(), trim(BaseHelper::getAdminPrefix(), '/').'/')
                    || !is_subclass_of($table, TableAbstract::class)) {
                    continue;
                }
                $permission = $route->getAction('permission') ?? $route->getName();
                if (!is_string($permission) || $permission === '') {
                    continue;
                }

                yield [$module['module'], $section, $permission, $table];
            }
        }
    }

    public function catalog(?User $actor = null): array
    {
        $out = [];
        foreach ($this->resources() as [$module, $section, $permission]) {
            if (!$actor || $actor->hasPermission($permission)) {
                $out[$module][$section['key']] = $this->label($section, $section['key']);
            }
        }

        return $out;
    }

    public function describe(string $module, string $resource, ?User $actor): array
    {
        foreach ($this->resources() as [$slug, $section, $permission, $table]) {
            if ($slug !== $module || $section['key'] !== $resource) {
                continue;
            }
            if ($actor && !$actor->hasPermission($permission)) {
                throw new AuthorizationException();
            }
            $fields = [];
            foreach ($section['fields'] as $field) {
                $fields[] = ['key'=>$field['name'], 'label'=>$this->label($field, $field['name']), 'type'=>$field['type']];
            }

            // Reuse native table scopes, aggregating the query without fetching any row values.
            $query = app($table)->query();
            $count = DB::query()->fromSub($query, 'visible_module_rows')->count();

            return compact('module', 'resource', 'fields') + ['record_count'=>$count, 'measured_at'=>now()->toIso8601String()];
        }

        throw new RuntimeException('module_resource_unavailable');
    }

    private function label(array $item, string $fallback): string
    {
        $key = app()->getLocale() === 'ar' ? 'label_ar' : 'label_en';

        return mb_substr(trim(strip_tags((string) ($item[$key] ?? $item['label_en'] ?? $fallback))), 0, 120);
    }
}
