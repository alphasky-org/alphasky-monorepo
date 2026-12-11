<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Base\Rules\OnOffRule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class SettingsFieldCatalog
{
    private const PAGES = [
        'general' => ['settings.general', 'Alphasky\Setting\Forms\GeneralSettingForm'],
        'admin-appearance' => ['settings.admin-appearance', 'Alphasky\Setting\Forms\AdminAppearanceSettingForm'],
        'cache' => ['settings.cache', 'Alphasky\Setting\Forms\CacheSettingForm'],
        'datatables' => ['settings.datatables', 'Alphasky\Setting\Forms\DataTableSettingForm'],
        'phone-number' => ['settings.phone-number.index', 'Alphasky\Setting\Forms\PhoneNumberSettingForm'],
        'media' => ['settings.media', 'Alphasky\Setting\Forms\MediaSettingForm'],
        'email' => ['settings.email', 'Alphasky\Setting\Forms\EmailSettingForm'],
        'email-branding' => ['settings.email.template', 'Alphasky\Setting\Forms\EmailTemplateSettingForm'],
        'email-templates' => ['settings.email.template'],
        'email-rules' => ['settings.email.rules', 'Alphasky\Setting\Forms\EmailRulesSettingForm'],
        'optimization' => ['optimize.settings', 'Alphasky\Optimize\Forms\Settings\OptimizeSettingForm'],
        'sitemap' => ['sitemap.settings', 'Alphasky\Sitemap\Forms\Settings\SitemapSettingForm'],
        'tracking' => ['settings.website-tracking', 'Alphasky\Theme\Forms\Settings\WebsiteTrackingSettingForm'],
        'api' => ['api.settings', 'Alphasky\Api\Forms\Settings\ApiSettingForm'],
        'blog' => ['blog.settings', 'Alphasky\Blog\Forms\Settings\BlogSettingForm'],
        'faq' => ['faqs.settings', 'Alphasky\Faq\Forms\Settings\FaqSettingForm'],
        'member' => ['member.settings', 'Alphasky\Member\Forms\Settings\MemberSettingForm'],
        'language' => ['languages.index', 'Alphasky\Language\Forms\Settings\LanguageSettingForm'],
        'permalinks' => ['slug.settings', 'Alphasky\Slug\Forms\SlugSettingForm'],
        'theme-appearance' => ['theme.options'],
    ];

    public static function pages(array $groups): array
    {
        foreach ($groups as $id => &$group) {
            [$name, $form] = array_pad(self::PAGES[$id] ?? [], 2, null);
            $name = $group['route'] ?? $name;
            $route = $name ? Route::getRoutes()->getByName($name) : null;
            $group += [
                'id' => $id,
                'route' => $name,
                'url' => $route ? route($name, [], false) : null,
                'read_permission' => $route?->getAction('permission') ?? $name,
                'permission' => $id === 'language' ? 'languages.edit' : ($route?->getAction('permission') ?? $name),
                'form' => $form,
                'title' => match ($id) {
                    'media' => trans('core/setting::setting.media.title'),
                    'permalinks' => trans('packages/slug::slug.settings.title'),
                    'email-templates' => trans('core/setting::setting.email.email_templates'),
                    'theme-appearance' => trans('packages/theme::theme.theme_options'),
                    default => Str::headline($id),
                },
                'installed' => (bool)$route,
                'storage' => 'settings',
            ];
        }

        return $groups;
    }

    public static function controls(array &$group, array $rules): array
    {
        $class = $group['form'] ?? null;
        if (!$class || !class_exists($class) || !$group['url']) {
            return [];
        }
        if ($class === 'Alphasky\Slug\Forms\SlugSettingForm' && !request()->route()) {
            return [];
        }
        $controls = [];
        $injectErrors = $class === 'Alphasky\Setting\Forms\MediaSettingForm' && !view()->shared('errors');
        if ($injectErrors) {
            // Blade inputs used while building this form normally receive the bag from web middleware.
            view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        }
        try {
            $form = $class::create();
        } finally {
            if ($injectErrors) {
                view()->share('errors', null);
            }
        }
        $group['title'] = self::text($form->getFormOption('section_title')) ?: $group['title'];
        $fields = $form instanceof \Alphasky\Setting\Forms\SettingForm ? $form->getCatalogFields() : $form->getFields();
        foreach ($fields as $name => $control) {
            $name = preg_replace('/\[\]$/', '', $name);
            if (!isset($rules[$name])) {
                continue;
            }
            $options = $control->getOptions();
            if (!in_array($name, $group['fields'], true)) {
                $controls[$name] = ['label' => self::text($options['label'] ?? '') ?: Str::headline($name)];
                continue;
            }
            $display = $options['selected'] ?? $options['value'] ?? $options['default_value'] ?? null;
            $controls[$name] = [
                'type' => class_basename($control),
                'display_value' => is_scalar($display) || is_array($display) ? $display : null,
                'label' => $options['label'] ?? '',
                'hint' => $options['help_block']['text'] ?? '',
                'options' => $options['choices'] ?? $options['values'] ?? [],
                'items' => isset($options['fields']) && is_array($options['fields']) ? self::items($options['fields']) : [],
            ];
        }

        return $controls;
    }

    public static function items(array $controls): array
    {
        $items = [];
        foreach ($controls as $control) {
            $attributes = $control['attributes'] ?? [];
            $key = $attributes['name'] ?? null;
            if (!is_string($key)) {
                continue;
            }
            $descriptor = self::field($key, [], [
                'label' => $control['label'] ?? '',
                'type' => $key === 'url' ? 'url' : ($control['type'] ?? 'text'),
                'options' => $attributes['choices'] ?? $attributes['list'] ?? $attributes['values'] ?? [],
            ]);
            $items[$key] = array_intersect_key($descriptor, array_flip(['label', 'type', 'choices', 'required']));
        }
        return $items;
    }

    public static function field(string $key, array $rules, array $description): array
    {
        $constraints = [];
        $choices = $description['options'] ?? [];
        $control = strtolower($description['type'] ?? '');
        foreach ($rules as $rule) {
            if ($rule instanceof OnOffRule) {
                $constraints[] = 'in:0,1';
            } elseif (is_string($rule) || $rule instanceof \Stringable) {
                $constraints[] = (string)$rule;
            }
        }
        foreach ($constraints as $rule) {
            if (!$choices && str_starts_with($rule, 'in:') && strlen($rule) > 3) {
                $values = str_getcsv(substr($rule, 3), ',', '"', '');
                $choices = array_combine($values, $values);
            }
        }
        $type = match (true) {
            str_contains($control, 'tagfield') => 'list',
            str_contains($control, 'repeater'), $key === 'email_template_social_links' => 'repeater',
            str_contains($control, 'onoff'), in_array('in:0,1', $constraints, true), str_contains($control, 'checkbox') => 'toggle',
            str_contains($control, 'color'), str_ends_with($key, '_color') => 'color',
            str_contains($control, 'font'), str_ends_with($key, '_font') => 'font',
            str_contains($control, 'image'), str_contains($control, 'mediaimage') => 'image',
            in_array('array', $constraints, true) => $choices ? 'multiselect' : 'list',
            !empty($choices) => 'select',
            str_contains($control, 'number'), in_array('numeric', $constraints, true), in_array('integer', $constraints, true) => 'number',
            str_contains($control, 'email'), in_array('email', $constraints, true), $key === 'email_from_address' => 'email',
            str_contains($control, 'textarea') => 'textarea',
            $control === 'url' => 'url',
            default => 'text',
        };
        $field = [
            'label' => self::text($description['label'] ?? '') ?: Str::headline($key),
            'type' => $type,
            'hint' => self::text($description['hint'] ?? ''),
            'required' => in_array('required', $constraints, true),
            'readable' => true,
            'writable' => true,
            'rules' => $constraints,
        ];
        if ($choices) {
            $field['choices'] = [];
            foreach ($choices as $value => $label) {
                if (is_scalar($label)) {
                    $field['choices'][] = ['value' => (string)$value, 'label' => self::text($label)];
                }
            }
        }
        if ($type === 'repeater') {
            $field['encoding'] = 'key_value_rows';
            $field['items'] = $description['items'] ?? [];
        } elseif (in_array($type, ['list','multiselect'], true)) {
            $field['encoding'] = str_contains($control, 'tagfield') ? 'tag_input_json' : 'list';
            $field['items'] = ['value' => ['label' => $field['label'], 'type' => $key === 'admin_email' || in_array($key, ['email_rules_blacklist_specified_emails', 'email_rules_exception_emails'], true) ? 'email' : 'text']];
        }
        return $field + array_intersect_key($description, array_flip(['section']));
    }

    public static function sensitive(string $key): bool
    {
        return (bool) preg_match('/password|passwd|passphrase|secret|token|credential|(?:access|api|secret|private|signing|encryption)[_-]?key|service[_-]?account|connection[_-]?string|custom_.*(?:js|css|html)|sendmail_path/i', $key);
    }

    public static function manual(string $key, array $field = []): array
    {
        $metadata = ['label' => self::text($field['label'] ?? '') ?: Str::headline($key), 'mode' => 'admin_only', 'readable' => false, 'writable' => false];
        if (isset($field['url']) && is_string($field['url']) && str_starts_with($field['url'], '/') && !str_starts_with($field['url'], '//')) {
            $metadata['url'] = $field['url'];
        }
        return $metadata;
    }

    private static function text(mixed $text): string
    {
        if (!is_scalar($text) && !$text instanceof \Stringable) {
            return '';
        }
        return trim(html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
