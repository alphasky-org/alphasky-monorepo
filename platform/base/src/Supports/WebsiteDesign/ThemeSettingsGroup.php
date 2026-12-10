<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Base\Rules\GoogleFontsRule;
use Alphasky\Theme\Events\RenderingThemeOptionSettings;
use Alphasky\Theme\Facades\ThemeOption;
use Alphasky\Theme\Http\Requests\UpdateOptionsRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Derive writable public theme options from the active theme's registered editor controls. */
final class ThemeSettingsGroup
{
    public static function definition(): array
    {
        RenderingThemeOptionSettings::dispatch();
        do_action(RENDERING_THEME_OPTIONS_PAGE);
        $request = new UpdateOptionsRequest();
        $nativeRules = apply_filters('core_request_rules', $request->rules(), $request);
        $rules = $descriptions = $manual = [];
        foreach (ThemeOption::getFields()['theme'] ?? [] as $id => $field) {
            $key = $field['attributes']['name'] ?? $id;
            if (!is_string($key) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_\-]{0,119}$/D', $key)) {
                continue;
            }

            $label = trim(strip_tags((string) ($field['label'] ?? $key)));
            $type = $field['type'] ?? '';
            if (in_array($type, ['helper', 'html', 'hidden'], true)) {
                continue;
            }
            $constraints = self::constraints($key, $field);
            if (!$constraints) {
                $manual[$key] = ['label' => $label, 'mode' => 'admin_only'];
                continue;
            }
            $rules[$key] = [...$constraints, ...Arr::wrap($nativeRules[$key] ?? [])];
            $attributes = $field['attributes'] ?? [];
            $default = $attributes['value'] ?? null;
            $descriptions[$key] = [
                'label' => $label,
                'type' => $type,
                'section' => $field['section_id'] ?? '',
                'hint' => $field['helper'] ?? '',
                'options' => $attributes['choices'] ?? $attributes['list'] ?? $attributes['values'] ?? [],
                'display_value' => is_scalar($default) || is_array($default) ? $default : null,
            ];
            if ($type === 'repeater') {
                $descriptions[$key]['items'] = SettingsFieldCatalog::items($field['attributes']['fields']);
            }
        }

        return [
            'fields' => array_keys($rules),
            'rules' => $rules,
            'descriptions' => $descriptions,
            'manual_fields' => $manual,
            'storage' => 'theme_options',
        ];
    }

    private static function constraints(string $key, array $field): array
    {
        if (SettingsFieldCatalog::sensitive($key) || preg_match('/tracking.code|(?:^|[_-])(?:script|javascript)(?:$|[_-])|custom.*(?:css|html|js)/i', $key)) {
            return [];
        }
        $attributes = $field['attributes'] ?? [];
        $type = $field['type'] ?? '';
        if (in_array($type, ['customSelect', 'customRadio', 'select', 'radio'], true)) {
            $choices = $attributes['choices'] ?? $attributes['list'] ?? $attributes['values'] ?? [];
            return is_array($choices) && $choices ? ['nullable', Rule::in(array_keys($choices))] : [];
        }
        if ($type === 'repeater') {
            // Use the native key/value entry layout, validating each configured subcontrol below.
            foreach ($attributes['fields'] ?? [] as $item) {
                $name = $item['attributes']['name'] ?? '';
                if (!$name || ($item['type'] ?? '') === 'repeater' || !self::constraints($name, $item)) {
                    return [];
                }
            }
            return !empty($attributes['fields']) ? ['nullable', 'array', 'list', 'max:100'] : [];
        }
        return match ($type) {
            'customColor', 'color' => ['nullable', 'string', in_array($key, ['site_ink','site_surface'], true) ? 'regex:/^#[a-fA-F0-9]{6}$/D' : 'regex:/^(?:#[a-fA-F0-9]{6}|transparent)$/D'],
            'onOff', 'checkbox' => ['in:0,1'],
            'number' => ['nullable', 'numeric', 'min:'.max(0, (float)($attributes['options']['min'] ?? 0)), 'max:'.min(1000000, (float)($attributes['options']['max'] ?? 1000000))],
            'googleFonts' => ['nullable', new GoogleFontsRule()],
            'coreIcon' => ['nullable', 'string', 'max:100', 'regex:/^[\w -]+$/D'],
            'email' => ['nullable', 'email', 'max:254'],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'mediaImage' => ['nullable', 'string', 'max:1024', 'regex:~^(?!/|.*(?:\.\.|://))[\pL\pN_ /().-]+$~uD'],
            'text', 'textarea' => preg_match('/url|website|href/i', $key)
                ? ['nullable', 'string', 'max:2048', 'regex:~^(?:https?://[^\s\\\\<>]+|/(?!/)[^\s\\\\<>]*)$~iD']
                : ['nullable', 'string', $type === 'text' ? 'max:512' : 'max:5000'],
            default => [],
        };
    }

    public static function validateRepeaters(array $values): void
    {
        foreach (ThemeOption::getFields()['theme'] ?? [] as $field) {
            $key = $field['attributes']['name'] ?? $field['id'];
            if (($field['type'] ?? '') !== 'repeater' || !isset($values[$key])) {
                continue;
            }
            $controls = [];
            foreach ($field['attributes']['fields'] as $item) {
                $name = $item['attributes']['name'];
                $controls[$name] = self::constraints($name, $item);
            }
            foreach ($values[$key] as $row) {
                Validator::make(['row' => $row], [
                    'row' => ['required', 'array', 'list', 'max:'.count($controls)],
                    'row.*' => ['required', 'array:key,value', 'required_array_keys:key,value'],
                    'row.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys($controls))],
                ])->validate();
                foreach ($row as $entry) {
                    Validator::make(['value' => $entry['value']], ['value' => $controls[$entry['key']]])->validate();
                }
            }
        }
    }
}
