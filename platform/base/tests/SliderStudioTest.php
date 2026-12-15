<?php
namespace Alphasky\Base\Supports\WebsiteDesign {
    function get_active_plugins() { return ['design_001122334455_slider','language','language-advanced']; }
    function is_plugin_active($plugin) { return in_array($plugin, get_active_plugins(), true); }
}
namespace {
use Alphasky\ACL\Models\User;
use Alphasky\Base\Supports\WebsiteDesign\SliderStudio;
use Alphasky\Language\Facades\Language;
use Alphasky\Theme\Facades\ThemeOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$root = dirname(__DIR__, 3);
$host = realpath($argv[1]);
putenv('ALPHASKY_SLIDER_STUDIO=true');
require $host.'/vendor/autoload.php';
require_once $root.'/platform/base/src/Supports/WebsiteDesign/ManagedHomepageSlider.php';
require_once $root.'/platform/base/src/Supports/WebsiteDesign/SliderStudio.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$storage = sys_get_temp_dir().'/slider-test-'.bin2hex(random_bytes(8));
mkdir($storage,0700);
$app->useStoragePath($storage);
config(['app.url'=>'https://fixture.example','cache.default'=>'array','session.driver'=>'array',
    'database.connections.studio'=>['driver'=>'sqlite','database'=>':memory:'],'database.default'=>'studio']);
if (DB::connection()->getDatabaseName() !== ':memory:') throw new LogicException('Test database required');
Http::preventStrayRequests();
view()->prependNamespace('packages/shortcode',$root.'/shortcode/resources/views');
view()->prependNamespace('packages/theme',$root.'/theme/resources/views');
app('translator')->addNamespace('packages/theme', $root.'/theme/resources/lang');
Language::swap(new class {
    public function getDefaultLocaleCode() { return 'en_US'; }
    public function getCurrentLocaleCode() { return 'en_US'; }
    public function getCurrentAdminLocaleCode() { return 'en_US'; }
    public function getActiveLanguage() { return collect(); }
    public function getHiddenLanguageText() { return ''; }
    public function getSupportedLocales() { return [
        'en'=>['lang_code'=>'en_US', 'lang_is_rtl'=>false, 'lang_name'=>'English'],
        'ar'=>['lang_code'=>'ar_JO', 'lang_is_rtl'=>true, 'lang_name'=>'العربية'],
    ]; }
    public function getLocalizedURL($locale, $url) { return $url.($locale==='ar'?'ar':''); }
});
$owner = new User();
$owner->forceFill(['id'=>7,'super_user'=>1]);
auth()->guard('web')->setUser($owner);
request()->setUserResolver(fn ()=>$owner);
$module = 'design_001122334455_slider';
$table = 's_'.$module.'_slides';
DB::statement('create table settings (id integer primary key, key text unique, value text, created_at text, updated_at text)');
DB::statement('create table languages (lang_id integer, lang_code text)');
DB::statement('create table pages (id integer, name text, status text, content text)');
DB::statement('create table pages_translations (pages_id integer, lang_code text, content text)');
DB::statement("create table $table (id integer, is_active text, sort_order integer, title text, description text, button_text text, button_url text, image text)");
DB::statement("create table ".$table."_translations (".$table."_id integer, lang_code text, title text, description text, button_text text)");
DB::table('settings')->insert(['key'=>'theme','value'=>'default']);
setting()->load(true);
DB::table('settings')->insert(['key'=>ThemeOption::getOptionKey('homepage_id'),'value'=>'1']);
DB::statement("create table media_folders (id integer, parent_id integer, name text, deleted_at text)");
DB::statement("create table personal_access_tokens (id integer, tokenable_id integer, name text, tokenable_type text)");
$tag = '[alphasky-managed-slider module="'.$module.'" headline="Energy"][/alphasky-managed-slider]';
DB::table('pages')->insert(['id'=>1,'status'=>'published','content'=>$tag]);
DB::table('pages_translations')->insert(['pages_id'=>1,'lang_code'=>'ar_JO','content'=>str_replace('Energy','الطاقة',$tag)]);
foreach ([1,2,3] as $id) {
    DB::table($table)->insert(['id'=>$id,'is_active'=>'1','sort_order'=>$id, 'title'=>'Solar '.$id, 'description'=>'Project '.$id, 'image'=>'test-'.$id.'.jpg']);
    DB::table($table.'_translations')->insert([$table.'_id'=>$id,'lang_code'=>'ar_JO','title'=>'شمس '.$id, 'description'=>'مشروع '.$id]);
}
$check = static function ($condition, $name) { if (!$condition) throw new LogicException($name); };
$studio = new SliderStudio();
app(Illuminate\Contracts\Debug\ExceptionHandler::class)->reportable(function (Throwable $e) {
    if ($e->getMessage()!=='unexpected_slider') echo get_class($e).' '.$e->getMessage()."\n";
    return false;
});
try {
    foreach (['classic.index','wowy-hero.index','publish'] as $suffix) {
        $route = app('router')->getRoutes()->getByName('theme.studio.'.$suffix);
        $check($route && in_array('auth', $route->middleware(), true)
            && $route->getAction('permission') === 'theme.options', 'Install the matching studio routes first');
    }
    $links = Alphasky\Base\Supports\WebsiteDesign\AdminScreenCatalog::links();
    $check(isset($links['screen.theme.studio.classic.index'], $links['screen.theme.studio.wowy-hero.index']), 'Preview routes missing from Copilot');
    $first = $studio->preview($owner,'wowy-hero');
    $check($first['current']==='classic' && count($first['frames'])===2,'Bilingual preview');
    $check(str_contains($first['frames']['ar_JO']['wowy-hero'],'شمس 3'),'Translated slides');
    $check(!DB::table('settings')->where('key','like','%managed_slider_template')->exists(),'Preview must not save');
    if (!empty($argv[2])) {
        foreach (['en','ar'] as $lang) {
            app()->setLocale($lang);
            file_put_contents($argv[2].'/'.$lang.'.html',view('packages/theme::partials.slider-review',$first)->render());
        }
    }
    $denied = new class extends User {
        public function hasPermission(string|array $permissions): bool { return false; }
    };
    $denied->id=7;
    try { $studio->publish($denied, $first['ticket']); throw new LogicException('Permission change ignored'); }
    catch (Illuminate\Auth\Access\AuthorizationException $expected) {}
    $other = clone $owner;
    $other->id=8;
    try { $studio->publish($other,$first['ticket']); throw new LogicException('Wrong actor accepted'); }
    catch (RuntimeException $e) { $check($e->getMessage()==='invalid_review','Reject foreign review'); }
    DB::table($table)->where('id',1)->update(['title'=>'Changed']);
    try { $studio->publish($owner,$first['ticket']); throw new LogicException('Stale review accepted'); }
    catch (RuntimeException $e) { $check($e->getMessage()==='stale_review','Reject drift'); }
    DB::table($table)->where('id',1)->update(['title'=>'Solar 1']);
    $broken = false;
    Http::fake(function ($request) use ($first,&$broken) {
        $locale = str_ends_with($request->url(),'/ar') ? 'ar_JO':'en_US';
        $template = $broken ? 'classic' : theme_option('managed_slider_template', 'classic');
        return Http::response($first['frames'][$locale][$template]);
    });
    $check($studio->publish($owner,$first['ticket'])==='published','Publish');
    $check($studio->publish($owner,$first['ticket'])==='published','Retry');
    $undo = $studio->preview($owner,'classic');
    $check($undo['undo'] && $studio->publish($owner,$undo['ticket'])==='restored','Undo');
    $retry = $studio->preview($owner,'wowy-hero');
    $broken = true;
    $check($studio->publish($owner,$retry['ticket'])==='reverted','Revert failed verification');
    $check(theme_option('managed_slider_template')==='classic','Reversion confirmed');
    $check(DB::table($table)->count()===3 && DB::table($table.'_translations')->count()===3,'Preserve rows');
    DB::table($table)->where('id','>',1)->update(['is_active'=>'0']);
    $single = $studio->preview($owner,'wowy-hero');
    $check(!str_contains($single['frames']['ar_JO']['wowy-hero'],'<button'), 'Single slide has no arrows');
    $check($single['pages']['ar_JO']['slides']->count() === 1,'Single active slide');
    echo "PASS bilingual slider preview, isolation, stale review, publish, replay, restore and failed verification.\n";
} catch (Throwable $error) {
    echo $error->getMessage()."\n".substr($error->getTraceAsString(),0,1200)."\n";
    foreach (glob($storage.'/logs/*') as $log) echo substr(file_get_contents($log),0,550);
    $failed = true;
} finally {
    app('files')->deleteDirectory($storage);
}
exit(isset($failed) ? 1 : 0);
}
