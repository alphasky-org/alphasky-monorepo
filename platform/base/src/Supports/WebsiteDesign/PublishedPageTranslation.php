<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Base\Supports\Language as LanguageCatalog;
use Alphasky\Page\Models\Page;
use Alphasky\Setting\Facades\Setting;
use Alphasky\Language\Facades\Language as SiteLanguage;
use Alphasky\Language\LanguageManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Translates published page fields through the same per-locale tables as the native page editor. */
final class PublishedPageTranslation
{
    public const PACKAGES = ['language', 'translation', 'language-advanced'];
    private const FIELDS = ['name', 'description', 'content'];

    public function __construct(private readonly PageTranslationText $text = new PageTranslationText())
    {
    }

    private function language(string $input): array
    {
        $normalize = static fn (string $value) => strtolower(str_replace('-', '_', $value));
        $id = $normalize($input);
        if (!preg_match('/^[a-z]{2,3}(?:_[a-z0-9]{2,8})?$/D', $id)) {
            throw new RuntimeException('invalid_site_language');
        }
        if (Schema::hasTable('languages')) {
            foreach (DB::table('languages')->orderBy('lang_order')->get(['lang_locale','lang_code']) as $row) {
                if (in_array($id, [$normalize($row->lang_code), $normalize($row->lang_locale)], true)) {
                    return ['code'=>$row->lang_code, 'locale'=>$row->lang_locale];
                }
            }
        }
        foreach (array_unique([$id, explode('_', $id)[0]]) as $candidate) {
            foreach (LanguageCatalog::getListLanguages() as $entry) {
                if (in_array($candidate, [$normalize($entry[0]), $normalize($entry[1])], true)) {
                    return ['locale'=>$entry[0], 'code'=>$entry[1]];
                }
            }
        }
        throw new RuntimeException('invalid_site_language');
    }

    private function defaultCode(): ?string
    {
        return Schema::hasTable('languages') ? DB::table('languages')->where('lang_is_default', 1)->value('lang_code') : null;
    }

    /** On first setup the framework locale can be English while all visitor-facing copy is Arabic. */
    public static function sourceLanguage(array $segments, string $fallback): string
    {
        $sample = implode(' ', $segments);
        $letters = preg_match_all('/\p{L}/u', $sample);
        if ($letters < 8) return $fallback;
        foreach (['Arabic'=>'ar', 'Hebrew'=>'he', 'Hangul'=>'ko', 'Hiragana'=>'ja', 'Greek'=>'el'] as $script=>$code) {
            if (preg_match_all('/\p{'.$script.'}/u', $sample) > $letters / 2) {
                // Persian, Urdu and other native Arabic-script settings take precedence.
                return $script === 'Arabic' && in_array(explode('_', $fallback)[0], ['fa','ur','ps','ckb'], true) ? $fallback : $code;
            }
        }
        return $fallback;
    }

    private function pages(?string $source, bool $lock, bool $homepageSlider)
    {
        $query = DB::table('pages')->where('status','published')->orderBy('id');
        if ($homepageSlider) $query->where('id',(int)theme_option('homepage_id'));
        if ($source && Schema::hasTable('language_meta')) {
            $query->whereNotExists(function ($meta) use ($source) {
                $meta->selectRaw('1')->from('language_meta')->whereColumn('reference_id','pages.id')
                    ->where('reference_type',Page::class)->where('lang_meta_code','!=',$source);
            });
        }
        return $query->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', ...self::FIELDS]);
    }

    private function field(string $field, string $value, callable $map, ?callable $links = null): string
    {
        return $field === 'name'
            ? $this->text->plain($value, $map)
            : $this->text->content($value, $map, $links);
    }

    private function snapshot(string $target, bool $lock = false, bool $homepageSlider = false): array
    {
        (new DesignUiBlocks())->bootRegistry();
        $default = $this->defaultCode();
        $pages = $this->pages($default, $lock, $homepageSlider);
        if ($homepageSlider && $pages->count() !== 1) throw new RuntimeException('published_homepage_unavailable');
        $segments = [];
        $revision = hash_init('sha256');
        foreach ($pages as $page) {
            $pageSegments = [];
            $collect = static function (string $phrase) use (&$pageSegments): string {
                $pageSegments[hash('sha256', $phrase)] = $phrase;
                return $phrase;
            };
            foreach (self::FIELDS as $field) $this->field($field, (string)$page->$field, $collect);
            $segments += $pageSegments;
            hash_update($revision, json_encode([(array)$page, $pageSegments], JSON_THROW_ON_ERROR));
        }
        $source = $default ?? $this->language(self::sourceLanguage($segments, (string)config('app.locale', 'en')))['code'];
        $target = $this->language($target)['code'];
        hash_update($revision, json_encode([$source, $target], JSON_THROW_ON_ERROR));
        $missing = [];
        $existing = Schema::hasTable('pages_translations')
            ? DB::table('pages_translations')->where('lang_code',$target)->whereIn('pages_id',$pages->pluck('id'))
                ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('pages_id') : collect();
        if ($source !== $target) {
            $collectMissing = static function (string $phrase) use (&$missing, $segments): string {
                $id = hash('sha256', $phrase);
                if (isset($segments[$id])) $missing[$id] = $phrase;
                return $phrase;
            };
            foreach ($pages as $page) {
                $translated = $existing->get($page->id);
                foreach (self::FIELDS as $field) {
                    $value = (string)($translated?->$field ?? '');
                    // Respect the editor's existing translation. Partially translated sections retain their own structure.
                    if ($field !== 'content' && trim($value) !== '') continue;
                    $this->field($field, trim($value) !== '' ? $value : (string)$page->$field, $collectMissing);
                }
            }
        }
        if ($homepageSlider) {
            $slidePhrases = ManagedHomepageSlider::phrases($pages->first()->content,$target);
            if ($source !== $target) $missing += $slidePhrases;
            $segments += $slidePhrases;
            hash_update($revision, json_encode(['homepage_slider',$slidePhrases], JSON_THROW_ON_ERROR));
        }
        $required = array_values(array_filter(self::PACKAGES, static fn ($package) => !is_file(base_path('platform/plugins/'.$package.'/plugin.json'))));
        $context = ['version'=>1, 'source_locale'=>$source, 'target_locale'=>$target, 'revision'=>hash_final($revision),
            'pages_count'=>$pages->count(), 'segments'=>$missing, 'required_packages'=>$required];
        if ($homepageSlider) $context['homepage_slider'] = true;
        return [$context, $pages, $existing, $segments];
    }

    public function inventory(string $target, bool $homepageSlider = false): array
    {
        if (Schema::hasTable('language_meta') && !is_plugin_active('language-advanced') && ($default = $this->defaultCode())
            && DB::table('language_meta')->where('reference_type',Page::class)->where('lang_meta_code','!=',$default)->exists()) {
            // Enabling Language Advanced would switch existing per-language page copies to a different storage model.
            throw new RuntimeException('legacy_page_translations_require_migration');
        }
        return $this->snapshot($target, false, $homepageSlider)[0];
    }

    private function ensureLanguages(array $source, array $target): void
    {
        $missing = array_filter([$source, $target], fn ($language) => !DB::table('languages')->where('lang_code',$language['code'])->exists());
        if ($missing) {
            (new DesignSettings())->asSiteOwner(function ($actor) use ($missing): void {
                foreach (array_column($missing, null, 'code') as $language) {
                    // Native language creation normally spans separate web requests. Its singleton memoizes active/default locales.
                    SiteLanguage::clearResolvedInstance(LanguageManager::class);
                    app()->forgetInstance(LanguageManager::class);
                    SiteLanguageOperation::run('languages.store', ['lang_locale'=>$language['locale'], 'lang_code'=>$language['code']], $actor);
                }
            });
            SiteLanguage::clearResolvedInstance(LanguageManager::class);
            app()->forgetInstance(LanguageManager::class);
        }
        if ($this->defaultCode() !== $source['code']) throw new RuntimeException('translation_source_changed');
        $hidden = json_decode((string)setting('language_hide_languages', '[]'), true) ?: [];
        $targetId = DB::table('languages')->where('lang_code', $target['code'])->value('lang_id');
        if (in_array($targetId, $hidden)) {
            // Expose only the explicitly requested locale; preserve all other visibility choices.
            $remaining = array_values(array_filter($hidden, fn ($id) => (string)$id !== (string)$targetId));
            Setting::set('language_hide_languages', json_encode($remaining, JSON_THROW_ON_ERROR))->save();
            SiteLanguage::clearCache();
        }
    }

    private function slugPaths($pages, string $source, string $target, string $urlLocale): array
    {
        $home = (int)theme_option('homepage_id');
        $paths = ['/' => '/'.$urlLocale];
        $pageUrls = [];
        if ($home) $pageUrls[$home] = $paths['/'];
        foreach (DB::table('slugs')->where('reference_type', Page::class)->whereIn('reference_id',$pages->pluck('id'))->lockForUpdate()->get() as $slug) {
            $key = ['lang_code'=>$target, 'slugs_id'=>$slug->id];
            $saved = DB::table('slugs_translations')->where($key)->lockForUpdate()->first();
            if ($source !== $target && empty($saved->key)) {
                DB::table('slugs_translations')->updateOrInsert($key, ['key'=>$slug->key, 'prefix'=>$saved->prefix ?? $slug->prefix ?? '']);
            }
            $path = '/'.trim(($slug->prefix ?? '').'/'.$slug->key, '/');
            $new = '/'.$urlLocale.'/'.trim(($saved->prefix ?? $slug->prefix ?? '').'/'.(($saved->key ?? '') ?: $slug->key), '/');
            $paths[$path] = $new;
            if ((int)$slug->reference_id !== $home) $pageUrls[$slug->reference_id] = $new;
        }
        if ($pages->contains(fn ($page) => !isset($pageUrls[$page->id]))) throw new RuntimeException('published_page_route_unavailable');
        return [$paths,$pageUrls];
    }

    private function localLink(string $url, array $paths): string
    {
        $parts = parse_url($url);
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || str_starts_with($url, '//')) return $url;
        if (isset($parts['scheme']) && !in_array($parts['scheme'], ['http','https'], true)) return $url;
        if (isset($parts['host']) && strcasecmp($parts['host'], (string)parse_url(config('app.url'), PHP_URL_HOST)) !== 0) return $url;
        if (isset($parts['port']) && $parts['port'] !== parse_url(config('app.url'), PHP_URL_PORT)) return $url;
        $path = $parts['path'] ?? (isset($parts['host']) ? '/' : '');
        $path = $path === '/' ? '/' : rtrim($path, '/');
        if (!isset($paths[$path])) return $url;
        return $paths[$path].(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    public function apply(array $plan): array
    {
        if (($plan['version'] ?? null) !== 1 || ($plan['action'] ?? '') !== 'site.translate_published'
            || !is_array($plan['translations'] ?? null) || !is_string($plan['target_locale'] ?? null)
            || !is_string($plan['revision'] ?? null)) throw new RuntimeException('invalid_translation_plan');
        foreach (self::PACKAGES as $package) if (!is_plugin_active($package)) throw new RuntimeException('translation_package_inactive');
        if (!\Alphasky\LanguageAdvanced\Supports\LanguageAdvancedManager::isSupported(Page::class)) {
            throw new RuntimeException('native_page_translations_unavailable');
        }
        foreach (['languages','pages_translations','slugs_translations'] as $table) {
            if (!Schema::hasTable($table)) throw new RuntimeException('translation_schema_unavailable');
        }
        return DB::transaction(function () use ($plan) {
            [$context, $pages, $existing, $segments] = $this->snapshot($plan['target_locale'], true, ($plan['homepage_slider'] ?? false) === true);
            $values = $plan['translations'];
            if (!hash_equals($context['revision'], $plan['revision']) || ($plan['source_locale'] ?? '') !== $context['source_locale']
                || $context['target_locale'] !== $plan['target_locale'] || array_diff_key($context['segments'],$values) || array_diff_key($values,$segments)) {
                throw new RuntimeException('translation_source_changed');
            }
            foreach ($values as $id => $value) {
                if (!is_string($value) || trim($value) === '' || mb_strlen($value)>max(800,6*mb_strlen($segments[$id]))
                    || preg_match('~[\x00-\x08\x0B\x0C\x0E-\x1F]|</?[a-z][^>]*>|\[/?[a-z][\w-]*(?:\s[^\]]*)?\]~iu',$value)) {
                    throw new RuntimeException('invalid_translated_text');
                }
            }
            $source = $this->language($context['source_locale']);
            $target = $this->language($context['target_locale']);
            $this->ensureLanguages($source, $target);
            [$paths,$pageUrls] = $this->slugPaths($pages,$source['code'],$target['code'],$target['locale']);
            $verification = [];
            foreach ($pages as $page) {
                $translated = $existing->get($page->id);
                $update = [];
                $samples = [];
                $changedContent = [];
                foreach (self::FIELDS as $field) {
                    $saved = (string)($translated?->$field ?? '');
                    if ($field !== 'content' && trim($saved) !== '') {
                        if ($field === 'name') $samples[$saved] = true;
                        continue;
                    }
                    $input = trim($saved) !== '' ? $saved : (string)$page->$field;
                    $map = static function (string $phrase) use ($values,&$samples,&$changedContent,$field) {
                        $value = $values[hash('sha256',$phrase)] ?? $phrase;
                        if (($field === 'name' || $field === 'content') && mb_strlen($value)>2) $samples[$value] = true;
                        if ($field === 'content' && $phrase !== $value) $changedContent[] = $value;
                        return $value;
                    };
                    $value = $this->field($field,$input,$map,fn ($url) => $this->localLink($url,$paths));
                    if (($field === 'name' && mb_strlen($value)>255) || ($field === 'description' && mb_strlen($value)>400)) {
                        throw new RuntimeException('translated_field_too_long');
                    }
                    if (!$translated || $value !== $saved) $update[$field] = $value;
                }
                if ($source['code'] !== $target['code'] && $update) {
                    DB::table('pages_translations')->updateOrInsert(['pages_id'=>$page->id,'lang_code'=>$target['code']],$update);
                }
                $content = (string)($update['content'] ?? $translated?->content ?? $page->content);
                $verification[] = [
                    'path'=>$pageUrls[$page->id], 'managed_slider'=>!empty($context['homepage_slider']),
                    'samples'=>array_values(array_unique($changedContent ?: array_keys($samples))),
                    'sections'=>PublishedTranslationSections::expected((string)$page->content,$content,$values),
                ];
                if (!empty($context['homepage_slider'])) {
                    ManagedHomepageSlider::replace($page,$content,$source['code'],$target['code'],$values);
                }
            }
            return ['target_locale'=>$target['code'], 'url_locale'=>$target['locale'], 'pages_count'=>$pages->count(),
                'translated_segments'=>count($values), 'verify'=>$verification];
        }, 3);
    }
}
