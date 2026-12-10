<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Illuminate\Support\Facades\Route;

/** Human-operated screens. Operation names describe capabilities; URLs always open native GET editors. */
final class NativeSettingsActions
{
    public static function forGroup(string $group, ?string $editor): array
    {
        if (!$editor) {
            return [];
        }
        $languageFields = [
            'lang_name' => 'text', 'lang_code' => 'language code', 'lang_locale' => 'locale',
            'lang_flag' => 'flag', 'lang_is_rtl' => 'boolean', 'lang_order' => 'number',
        ];
        $actions = match ($group) {
            'language' => [
                'languages.store' => ['Add language', $languageFields],
                'languages.edit' => ['Edit language', ['lang_id'=>'record ID', ...$languageFields]],
                'languages.set.default' => ['Set the default language', ['lang_id'=>'record ID']],
                'languages.destroy' => ['Delete language', ['id'=>'record ID']],
            ],
            'media' => [
                'settings.media.generate-thumbnails' => ['Regenerate media thumbnails', ['total'=>'count','offset'=>'number','limit'=>'number']],
            ],
            'email' => [
                'settings.email.test.send' => ['Send test email', ['email'=>'email','template'=>'optional registered template']],
            ],
            'email-templates' => [
                'settings.email.template.update' => ['Edit registered email template body', ['type'=>'template type','module'=>'module','template'=>'template name','email_subject'=>'subject','email_content'=>'template source']],
                'settings.email.template.restore' => ['Restore a template to its registered default', ['type'=>'template type','module'=>'module','template'=>'template name']],
                'settings.email.template.preview' => ['Preview an email template', ['type'=>'template type','module'=>'module','template'=>'template name']],
            ],
            'api' => [
                'api.sanctum-token.store' => ['Create access token', ['name'=>'text','abilities'=>'array']],
                'api.sanctum-token.destroy' => ['Revoke access token', ['sanctum_token'=>'record ID']],
                'api.send-notification' => ['Send push notification', ['title'=>'text','message'=>'textarea','target'=>'audience','action_url'=>'url','image_url'=>'url']],
                'api.upload-service-account' => ['Upload Firebase service account', ['service_account_file'=>'private JSON file']],
                'api.remove-service-account' => ['Remove Firebase service account', []],
                'api.device-tokens-stats' => ['View delivery-device statistics', []],
            ],
            'sitemap' => [
                'sitemap.settings.generate-key' => ['Generate IndexNow key', []],
                'sitemap.settings.create-key-file' => ['Publish IndexNow verification file', []],
                'sitemap.settings.submit-sitemap' => ['Submit sitemap to IndexNow', []],
            ],
            default => [],
        };

        $result = [];
        $actor = request()->user();
        foreach ($actions as $name => [$label, $parameters]) {
            $route = Route::getRoutes()->getByName($name);
            if (!$route) {
                continue;
            }
            $permission = $route->getAction('permission') ?? $name;
            if ($actor instanceof User && !$actor->hasAnyPermission((array)$permission)) {
                continue;
            }
            $result[$name] = [
                'label' => $label, 'mode' => 'admin_only', 'url' => $editor,
                'permission' => $permission, 'parameters' => $parameters,
            ];
        }

        return $result;
    }
}
