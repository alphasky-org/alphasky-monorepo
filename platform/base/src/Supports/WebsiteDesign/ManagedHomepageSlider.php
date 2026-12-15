<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Language\Facades\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ManagedHomepageSlider
{
    public const TAG = 'alphasky-managed-slider';

    private static function table(string $module): string
    {
        if (!preg_match('/^design_[0-9a-f]{12}_slider$/D', $module) || !is_plugin_active($module)) {
            throw new RuntimeException('managed_slider_unavailable');
        }
        return 's_'.$module.'_slides';
    }

    private static function section(string $content): array
    {
        $chunks = SiteControlPanel::chunks($content);
        $found = [];
        foreach ($chunks as $index => $chunk) {
            $name = $chunk['name'] ?? '';
            if ($name === self::TAG || preg_match('/^design-([0-9a-f]{12})-frontend-slider$/D', $name, $match)) {
                $attrs = shortcode()->getCompiler()->getAttributes($chunk['raw']);
                $module = $name === self::TAG ? ($attrs['module'] ?? '') : 'design_'.$match[1].'_slider';
                $schema = shortcode()->getAll()[$name]['design_schema']['fields'] ?? [];
                $defaults = array_column($schema, 'default', 'name');
                $options = $attrs + $defaults;
                $rows = $options['slides'] ?? [];
                $found[] = [$index, $module, $options, is_string($rows) ? SiteControlPanel::decodeRows($rows) : $rows, $name === self::TAG];
            }
        }
        if (count($found) !== 1) throw new RuntimeException('expected_one_homepage_slider');
        return [$chunks, ...$found[0]];
    }

    public static function check(string $content): void
    {
        [,,$module] = self::section($content);
        $table = self::table($module);
        if (!Schema::hasColumns($table, ['id','title','description','image','button_text','button_url','sort_order','is_active'])
            || !Schema::hasColumns($table.'_translations', ['lang_code',$table.'_id','title','description','button_text'])) {
            throw new RuntimeException('managed_slider_schema_unavailable');
        }
    }

    private static function bind(array $section): string
    {
        [$chunks,$index,$module,$options] = $section;
        $attrs = ['module'=>$module] + array_intersect_key($options, array_flip(['headline','layout','hero_primary','hero_accent','hero_height']));
        $chunks[$index]['raw'] = shortcode()->generateShortcode(self::TAG,$attrs);
        return implode('',array_column($chunks,'raw'));
    }

    /** Called inside the page transaction. Seed only an empty module and keep existing admin records authoritative. */
    public static function replace(object $page, string $localizedContent, string $source, string $target, array $translations): void
    {
        $original = self::section($page->content);
        $localized = self::section($localizedContent);
        $module = $original[2];
        if ($localized[2] !== $module) throw new RuntimeException('managed_slider_changed');
        $table = self::table($module);
        $rows = DB::table($table)->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
        $localizedSeeds = [];
        if ($rows->isEmpty() && !$original[5]) {
            foreach ($original[4] as $index=>$row) {
                $title = (string)($row['title'] ?? '');
                if ($title === '' || mb_strlen($title)>190) throw new RuntimeException('managed_slider_invalid_title');
                $id = DB::table($table)->insertGetId(['title'=>$title,'description'=>$row['text'] ?? '', 'image'=>$row['image'] ?? '',
                    'button_text'=>$row['button_text'] ?? null,'button_url'=>$row['button_url'] ?? null,
                    'sort_order'=>$index,'is_active'=>'1','created_at'=>now(),'updated_at'=>now()]);
                if (count($localized[4]) === count($original[4]) && isset($localized[4][$index])) {
                    $copy = $localized[4][$index];
                    $localizedSeeds[$id] = ['title'=>$copy['title'] ?? '', 'description'=>$copy['text'] ?? '', 'button_text'=>$copy['button_text'] ?? ''];
                }
            }
            $rows = DB::table($table)->orderBy('sort_order')->orderBy('id')->get();
        }
        if ($source !== $target) {
            foreach ($rows as $row) {
                if ((string)$row->is_active !== '1') continue;
                $key = [$table.'_id'=>$row->id,'lang_code'=>$target];
                $saved = DB::table($table.'_translations')->where($key)->lockForUpdate()->first();
                $fields = [];
                foreach (['title','description','button_text'] as $field) {
                    if (trim((string)($saved->$field ?? '')) !== '' || trim((string)$row->$field) === '') continue;
                    $local = $localizedSeeds[$row->id][$field] ?? '';
                    $fields[$field] = $local !== '' && $local !== $row->$field ? $local : (new PageTranslationText())->plain($row->$field, static fn ($text) => $translations[hash('sha256',$text)] ?? $text);
                }
                if ($fields) DB::table($table.'_translations')->updateOrInsert($key,$fields);
            }
            DB::table('pages_translations')->where(['pages_id'=>$page->id,'lang_code'=>$target])->update(['content'=>self::bind($localized)]);
        }
        DB::table('pages')->where('id',$page->id)->update(['content'=>self::bind($original)]);
    }

    /** Include existing, public admin-managed copy in the provider batch. */
    public static function phrases(string $content, string $target): array
    {
        self::check($content);
        [,,$module] = self::section($content);
        $phrases = [];
        foreach (self::rows($module,$target) as $row) {
            foreach (['title','description','button_text'] as $field) {
                if (trim((string)$row->{'localized_'.$field}) !== '') continue;
                (new PageTranslationText())->plain((string)$row->$field, static function ($text) use (&$phrases) {
                    $phrases[hash('sha256',$text)] = $text;
                    return $text;
                });
            }
        }
        return $phrases;
    }

    private static function rows(string $module, string $locale)
    {
        $table = self::table($module);
        return DB::table($table.' as slide')->leftJoin($table.'_translations as t',function ($join) use ($table,$locale) {
            $join->on('t.'.$table.'_id','=','slide.id')->where('t.lang_code','=',$locale);
        })->where('slide.is_active','1')->orderBy('slide.sort_order')->orderBy('slide.id')
            ->get(['slide.*','t.title as localized_title','t.description as localized_description','t.button_text as localized_button_text']);
    }

    public static function registerPresentationOptions(): void
    {
        foreach (get_active_plugins() as $plugin) {
            if (preg_match('/^design_[0-9a-f]{12}_slider$/D', $plugin)) {
                $label = static fn ($key) => trans('packages/shortcode::shortcode.slider_'.$key);
                theme_option()->setField([
                    'id'=>'managed_slider_template', 'section_id'=>'opt-text-subsection-general', 'shared'=>true,
                    'type'=>'customSelect', 'label'=>$label('template'), 'attributes'=>[
                        'name'=>'managed_slider_template', 'list'=>['classic'=>$label('classic'),'wowy-hero'=>$label('hero')],
                        'value'=>'classic','options'=>['class'=>'form-control'],
                    ],
                ])->setField([
                    'id'=>'managed_slider_images', 'section_id'=>'opt-text-subsection-general', 'shared'=>true,
                    'type'=>'repeater', 'label'=>$label('fallbacks'), 'helper'=>$label('hint'), 'attributes'=>[
                        'name'=>'managed_slider_images','fields'=>[[
                            'type'=>'mediaImage','label'=>$label('image'),'attributes'=>['name'=>'image','value'=>null],
                        ]],
                    ],
                ]);
                return;
            }
        }
    }

    public static function render($shortcode): string
    {
        $module = (string)$shortcode->module;
        if (!preg_match('/^design_[0-9a-f]{12}_slider$/D',$module) || !is_plugin_active($module) || !is_plugin_active('language')) return '';
        $slides = self::rows($module,(string)(Language::getCurrentLocaleCode() ?: app()->getLocale()));
        return self::presentation($shortcode, $module, $slides, (string) theme_option('managed_slider_template'));
    }

    /** Read the existing binding without seeding rows or rewriting page content. */
    public static function previewSource(string $content, string $locale): array
    {
        [,,$module,$options,,$bound] = self::section($content);
        if (!$bound) throw new RuntimeException('managed_slider_binding_required');
        $slides = self::rows($module, $locale);
        if ($slides->isEmpty()) throw new RuntimeException('managed_slider_empty');
        $shortcode = (object) ($options + ['headline'=>'','layout'=>'','hero_height'=>'','hero_primary'=>'','hero_accent'=>'']);
        return compact('shortcode', 'module', 'slides');
    }

    public static function presentation(object $shortcode, string $module, $slides, string $template): string
    {
        if ($template === 'wowy-hero' && $slides->isNotEmpty()) {
            $fallbacks = SiteControlPanel::decodeRows((string)theme_option('managed_slider_images','[]'));
            return view('packages/shortcode::sliders.wowy-hero',compact('shortcode','module','slides','fallbacks'))->render();
        }
        return view('packages/shortcode::managed-slider',compact('shortcode','module','slides'))->render();
    }
}
