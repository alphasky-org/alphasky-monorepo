<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Supports\Language;
use Alphasky\Language\Http\Controllers\LanguageController;
use Alphasky\Language\Http\Requests\LanguageRequest;
use Alphasky\Language\LanguageManager;
use Alphasky\Language\Models\Language as LanguageModel;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

final class SiteLanguageOperation
{
    public static function run(string $name, array $values, User $actor): array
    {
        $controller = app(LanguageController::class);
        $model = null;
        if ($name !== 'languages.store') {
            $model = LanguageModel::query()->findOrFail($values['lang_id'] ?? $values['id']);
        }
        if ($name === 'languages.destroy') {
            if ($model->lang_is_default) {
                throw new RuntimeException('default_language_cannot_be_deleted');
            }
            app(LanguageController::class)->destroy($model->getKey())->processDelete();
            if (LanguageModel::query()->find($model->getKey())) {
                throw new RuntimeException('settings_operation_failed');
            }

            return ['id' => $model->getKey(), 'deleted' => true];
        }
        if (in_array($name, ['languages.store', 'languages.edit'], true)) {
            $locale = $values['lang_locale'] ?? $model?->lang_locale;
            $languages = Language::getListLanguages();
            $defaults = $languages[$locale] ?? collect($languages)->first(fn ($row) => $row[0] === $locale);
            if (! $defaults) {
                throw new RuntimeException('invalid_site_language');
            }
            $values += ['lang_locale' => $locale, 'lang_name' => $model?->lang_name ?? $defaults[2],
                'lang_flag' => $model?->lang_flag ?? $defaults[4], 'lang_code' => $model?->lang_code ?? $defaults[1],
                'lang_order' => $model?->lang_order ?? 0, 'lang_is_rtl' => $model?->lang_is_rtl ?? (int) ($defaults[3] === 'rtl')];
        }
        $request = LanguageRequest::create('/', 'POST', $values);
        $request->setUserResolver(fn () => $actor);
        if ($name === 'languages.set.default') {
            $response = $controller->getSetDefault($request);
            if ($response->isError() || ! $model->refresh()->lang_is_default) {
                throw new RuntimeException('settings_operation_failed');
            }

            return ['id' => $model->getKey(), 'default' => true];
        }
        Validator::make($values, array_replace($request->rules(), [
            'lang_flag' => ['required', 'string', Rule::in(array_keys(Language::getListLanguageFlags()))],
            'lang_order' => ['integer', 'min:0', 'max:65535'],
        ]))->validate();
        if (LanguageModel::query()->where('lang_code', $values['lang_code'])
            ->when($model, fn ($query) => $query->where('lang_id', '!=', $model->getKey()))->exists()) {
            throw new RuntimeException('site_language_exists');
        }
        $response = $name === 'languages.store' ? $controller->store($request, app(LanguageManager::class)) : $controller->update($request);
        $saved = LanguageModel::query()->where('lang_code', $values['lang_code'])->first();
        if ($response->isError() || ! $saved || $saved->lang_locale !== $values['lang_locale'] || $saved->lang_name !== $values['lang_name']) {
            throw new RuntimeException('settings_operation_failed');
        }

        return ['id' => $saved->getKey(), 'locale' => $saved->lang_locale, 'code' => $saved->lang_code];
    }
}
