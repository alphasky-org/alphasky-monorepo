<?php
namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\LanguageAdvanced\Supports\LanguageAdvancedManager;
use Alphasky\Page\Models\Page;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PageLocales
{
    public static function options(): array
    {
        if (!is_plugin_active('language') || !is_plugin_active('language-advanced')
            || !LanguageAdvancedManager::isSupported(Page::class)) return [];
        $inventory = SiteLanguages::inventory();
        return DB::table('languages')->whereIn('lang_code', $inventory['enabled'])
            ->orderByDesc('lang_is_default')->orderBy('lang_order')->get()
            ->map(fn ($row) => ['code'=>$row->lang_code,'name'=>$row->lang_name,
                'default'=>$row->lang_code === $inventory['default'],'rtl'=>(bool)$row->lang_is_rtl])->all();
    }

    public static function read(int $id, array $source, ?string $code, bool $lock): array
    {
        $options = self::options();
        if (!$options && $code === null) return $source;
        $locale = collect($options)->firstWhere('code', $code ?? $options[0]['code'] ?? '');
        if (!$locale) throw new RuntimeException('invalid_page_language');
        $source['locale'] = $locale;
        if ($locale['default']) return $source;

        $query = DB::table('pages_translations')->where(['lang_code'=>$code,'pages_id'=>$id]);
        $slug = DB::table('slugs')->where(['reference_type'=>Page::class,'reference_id'=>$id]);
        $slugId = ($lock ? $slug->lockForUpdate() : $slug)->value('id');
        $translated = DB::table('slugs_translations')->where(['lang_code'=>$code,'slugs_id'=>$slugId]);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        $key = ($lock ? $translated->lockForUpdate() : $translated)->value('key');
        $source['missing'] = !$row;
        $source['name'] = $row->name ?? $source['name'];
        $source['content'] = $row->content ?? $source['content'];
        $source['metadata']['description'] = $row ? (string)$row->description : $source['metadata']['description'];
        $source['slug'] = $key ?: $source['slug'];
        return $source;
    }

    public static function save(Page $page, $slug, array $input, string $content): void
    {
        $code = $input['page_language'];
        $changes = $input['page_changes'] ?? [];
        if (array_diff_key($changes,['description'=>1])) throw new RuntimeException('invalid_block_fields');
        $changes = SiteEditorSchema::changes($page,$changes);
        if ($input['slug'] !== '') {
            if (!$slug) throw new RuntimeException('invalid_slug');
            $prefix = $slug->prefix ?? '';
            if (DB::table('slugs_translations')->where(['lang_code'=>$code,'key'=>$input['slug'],'prefix'=>$prefix])
                ->where('slugs_id','!=',$slug->id)->exists()) throw new RuntimeException('slug_taken');
            DB::table('slugs_translations')->updateOrInsert(['lang_code'=>$code,'slugs_id'=>$slug->id],
                ['key'=>$input['slug'],'prefix'=>$prefix]);
        }
        DB::table('pages_translations')->updateOrInsert(['lang_code'=>$code,'pages_id'=>$page->id],
            $changes + ['name'=>strip_tags($input['name']),'content'=>$content]);
    }
}
