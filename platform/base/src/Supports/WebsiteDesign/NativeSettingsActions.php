<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Facades\BaseHelper;
use Alphasky\Base\Supports\Language;
use Alphasky\Language\Models\Language as LanguageModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/** The only operation identifiers accepted by the signed worker and the owner bridge. */
final class NativeSettingsActions
{
    private static function definitions(): array
    {
        $text = ['type' => 'text', 'required' => true];
        $number = ['type' => 'number', 'required' => true];
        $template = ['type' => 'select', 'source' => 'templates', 'required' => true];
        $languageId = ['type' => 'select', 'source' => 'languages', 'required' => true];
        $optional = ['type' => 'text', 'required' => false];
        $language = ['lang_locale' => ['type' => 'select', 'source' => 'site_locales', 'required' => true],
            'lang_name' => $optional, 'lang_code' => $optional, 'lang_flag' => $optional,
            'lang_is_rtl' => ['type' => 'toggle', 'required' => false], 'lang_order' => ['type' => 'number', 'required' => false]];
        $record = static fn (string $group, string $label, array $parameters = [], bool $readOnly = false) => ['group' => $group, 'label' => $label, 'parameters' => $parameters, 'read_only' => $readOnly];

        return [
            'languages.store' => $record('language', 'Add a site language', $language),
            'languages.edit' => $record('language', 'Edit a site language', ['lang_id' => $languageId] + array_replace($language, ['lang_locale' => ['type' => 'select', 'source' => 'site_locales', 'required' => false]])),
            'languages.set.default' => $record('language', 'Set default site language', ['lang_id' => $languageId]),
            'languages.destroy' => $record('language', 'Delete a site language', ['id' => $languageId]),
            'settings.media.generate-thumbnails' => $record('media', 'Regenerate media thumbnails'),
            'settings.media.thumbnail-status' => $record('media', 'Check thumbnail generation progress', [], true) + ['route' => 'settings.media'],
            'settings.email.test.send' => $record('email', 'Send test email', ['email' => ['type' => 'email', 'required' => true],
                'template' => array_replace($template, ['required' => false, 'source' => 'mail_messages'])]),
            'settings.email.template.preview' => $record('email-templates', 'Preview template text and editable sections', ['template' => $template], true),
            'settings.email.template.update' => $record('email-templates', 'Edit template text', ['template' => $template, 'segment' => $number,
                'text' => ['type' => 'textarea', 'required' => true], 'revision' => ['type' => 'text', 'required' => true]]),
            'settings.email.template.restore' => $record('email-templates', 'Restore default email template', ['template' => $template]),
            'api.sanctum-token.store' => $record('api', 'Create API access token', ['name' => $text]) + ['permission' => 'api.sanctum-token.create'],
            'api.sanctum-token.destroy' => $record('api', 'Revoke my API access token', ['sanctum_token' => ['type' => 'select', 'source' => 'tokens', 'required' => true]]),
            'api.send-notification' => $record('api', 'Send device notification', ['title' => $text, 'message' => ['type' => 'textarea', 'required' => true],
                'target' => ['type' => 'select', 'required' => true, 'choices' => self::choices(['all', 'ios', 'android', 'members'])],
                'action_url' => ['type' => 'url', 'required' => false], 'image_url' => ['type' => 'url', 'required' => false]]),
            'api.device-tokens-stats' => $record('api', 'View device statistics', [], true),
            'sitemap.settings.generate-key' => $record('sitemap', 'Generate IndexNow key'),
            'sitemap.settings.create-key-file' => $record('sitemap', 'Publish IndexNow verification file'),
            'sitemap.settings.submit-sitemap' => $record('sitemap', 'Submit sitemap to IndexNow'),
        ] + SiteMaintenanceOperations::definitions();
    }

    public static function forGroup(string $group, ?string $editor): array
    {
        if (! $editor) {
            return [];
        }
        $result = [];
        $actor = request()->user();
        foreach (self::definitions() as $name => $definition) {
            if ($definition['group'] !== $group) {
                continue;
            }
            $route = Route::getRoutes()->getByName($definition['route'] ?? $name);
            if (! $route) {
                continue;
            }
            $permission = $definition['permission'] ?? $route->getAction('permission') ?? $name;
            if ($actor instanceof User && ! self::allowed($actor, $permission)) {
                continue;
            }
            foreach ($definition['parameters'] as &$parameter) {
                if (isset($parameter['source'])) {
                    $parameter['choices'] = self::options($parameter['source'], $actor instanceof User ? $actor : null);
                    unset($parameter['source']);
                }
            }
            unset($parameter);
            $result[$name] = $definition + ['mode' => 'execute', 'url' => $editor, 'permission' => $permission,
                'requires_confirmation' => ! ($definition['read_only'] ?? false)];
        }

        return $result;
    }

    public static function choices(array $values): array
    {
        return array_map(static fn ($value) => ['value' => $value, 'label' => (string) $value], array_values($values));
    }

    private static function options(string $source, ?User $actor): array
    {
        return match ($source) {
            'site_locales' => collect(Language::getLocales())->map(fn ($label, $value) => compact('value', 'label'))->values()->all(),
            'templates' => EmailTemplateOperation::choices(),
            'mail_messages' => EmailTemplateOperation::choices(true),
            'backups' => SiteMaintenanceOperations::backupChoices(),
            'languages' => LanguageModel::query()->orderBy('lang_order')->get(['lang_id', 'lang_name', 'lang_code'])
                ->map(fn ($lang) => ['value' => $lang->lang_id, 'label' => $lang->lang_name.' ('.$lang->lang_code.')'])->all(),
            'tokens' => $actor ? $actor->tokens()->latest('id')->limit(200)->get(['id', 'name'])
                ->map(fn ($token) => ['value' => $token->id, 'label' => $token->name])->all() : [],
            default => [],
        };
    }

    public static function definition(string $name): array
    {
        $def = self::definitions()[$name] ?? null;
        $route = $def ? Route::getRoutes()->getByName($def['route'] ?? $name) : null;
        if (! $route) {
            throw new RuntimeException('unsupported_settings_operation');
        }
        $def['permission'] ??= $route->getAction('permission') ?: $name;

        return $def;
    }

    private static function allowed(User $actor, string|array $permissions): bool
    {
        foreach ((array) $permissions as $permission) {
            if ($permission === 'superuser' ? ! $actor->isSuperUser() : ! $actor->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    public static function authorize(User $actor, string $name): void
    {
        if (! self::allowed($actor, self::definition($name)['permission'])) {
            throw new AuthorizationException;
        }
    }

    public static function validate(array $plan): array
    {
        $name = $plan['operation'] ?? null;
        $parameters = $plan['parameters'] ?? null;
        if (! is_string($name) || ! is_array($parameters) || ($parameters && array_is_list($parameters))
            || (isset($plan['confirmed']) && ! is_bool($plan['confirmed']))) {
            throw new RuntimeException('invalid_settings_plan');
        }
        $def = self::definition($name);
        if (array_diff_key($parameters, $def['parameters'])) {
            throw new RuntimeException('invalid_settings_plan');
        }
        $rules = [];
        foreach ($def['parameters'] as $key => $field) {
            $rules[$key] = [($field['required'] ?? false) ? 'required' : 'nullable', ...match ($field['type']) {
                'number' => ['integer'], 'toggle' => ['boolean'], 'email' => ['email', 'max:254'], 'url' => ['url:http,https', 'max:2048'],
                'list' => ['array', 'list', 'max:100'], 'select' => [],
                default => ['string', 'max:10000'],
            }];
            if (isset($field['choices']) && $field['choices']) {
                $rules[$key][] = Rule::in(array_column($field['choices'], 'value'));
            }
            if (isset($parameters[$key]) && ! is_scalar($parameters[$key]) && $field['type'] !== 'list') {
                throw new RuntimeException('invalid_settings_plan');
            }
        }
        Validator::make($parameters, $rules)->validate();

        return $def;
    }

    public static function run(User $actor, string $requestId, array $plan): array
    {
        $name = $plan['operation'];
        $parameters = $plan['parameters'];
        $def = self::validate($plan);
        self::authorize($actor, $name);
        if (! ($def['read_only'] ?? false)) {
            if (($plan['confirmed'] ?? false) !== true) {
                throw new RuntimeException('settings_confirmation_required');
            }
            if (BaseHelper::hasDemoModeEnabled()) {
                throw new RuntimeException('settings_operation_disabled');
            }
        }
        $observation = match (true) {
            str_starts_with($name, 'languages.') => SiteLanguageOperation::run($name, $parameters, $actor),
            str_starts_with($name, 'settings.email.') => EmailTemplateOperation::run($name, $parameters, $actor),
            $name === 'settings.media.generate-thumbnails' => SiteThumbnailJob::start($requestId, $actor),
            $name === 'settings.media.thumbnail-status' => SiteThumbnailJob::status($actor),
            str_starts_with($name, 'api.') => SiteUtilityOperation::api($name, $parameters, $actor, $requestId),
            str_starts_with($name, 'sitemap.') => SiteUtilityOperation::indexNow($name),
            default => SiteMaintenanceOperations::run($name, $parameters, $actor),
        };

        return ['verified' => true, 'action' => 'settings.operation', 'operation' => $name, 'observation' => $observation];
    }
}
