<?php

namespace Alphasky\Base\Supports\WebsiteDesign {
    function theme_option($key, $default = '') { return $key === 'homepage_id' ? 1 : $default; }
    function setting($key, $default = null) { return $default; }
    function is_plugin_active($name) { return $name === 'design_0123456789ab_slider' || in_array($name, PublishedPageTranslation::PACKAGES, true); }
}

namespace {
use Alphasky\Base\Supports\WebsiteDesign\DesignUiBlocks;
use Alphasky\Base\Supports\WebsiteDesign\DesignSiteClient;
use Alphasky\Base\Supports\WebsiteDesign\PublishedPageTranslation;
use Alphasky\Base\Supports\WebsiteDesign\PublishedTranslationInstaller;
use Alphasky\Page\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

$host = realpath($argv[1]);
require $host.'/vendor/autoload.php';
require_once dirname(__DIR__).'/src/Supports/WebsiteDesign/ManagedHomepageSlider.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$src = dirname(__DIR__).'/src/Supports/WebsiteDesign/';
foreach (['DesignUiBlocks','DesignSiteClient','PageTranslationText','ManagedHomepageSlider','PublishedTranslationSections','PublishedPageTranslation','DesignCatalogInstaller','PublishedTranslationInstaller'] as $class) require_once $src.$class.'.php';
(new ReflectionProperty(DesignUiBlocks::class, 'registryBooted'))->setValue(null, true);

function check(bool $ok, string $message): void { if (!$ok) throw new LogicException($message); }
function rejects(callable $test, string $message): void {
    try { $test(); } catch (RuntimeException $error) { check($error->getMessage() === $message, $error->getMessage()); return; }
    throw new LogicException('Expected '.$message);
}

config(['database.default'=>'translation_fixture','database.connections.translation_fixture'=>['driver'=>'sqlite','database'=>':memory:'],
    'app.url'=>'https://tenant.example','app.locale'=>'en','cache.default'=>'array']);
DB::setDefaultConnection('translation_fixture');
Schema::create('pages',function ($t) { $t->id(); $t->string('status'); $t->string('name'); $t->text('description')->nullable(); $t->text('content'); });
Schema::create('slugs',function ($t) { $t->id(); $t->string('key'); $t->string('prefix'); $t->integer('reference_id'); $t->string('reference_type'); });
Schema::create('languages',function ($t) { $t->id('lang_id'); $t->string('lang_code'); $t->string('lang_locale'); $t->boolean('lang_is_default'); $t->integer('lang_order')->default(0); });
Schema::create('pages_translations',function ($t) { $t->string('lang_code'); $t->integer('pages_id'); $t->string('name')->nullable(); $t->text('description')->nullable(); $t->text('content')->nullable(); $t->primary(['lang_code','pages_id']); });
Schema::create('slugs_translations',function ($t) { $t->string('lang_code'); $t->integer('slugs_id'); $t->string('prefix')->nullable(); $t->string('key')->nullable(); $t->primary(['lang_code','slugs_id']); });
$dbPages = DB::table('pages');
$arabic = 'نقدم حلول الطاقة المتجددة في جميع أنحاء المملكة';
$home = '<h1>'.$arabic.'</h1><a href="/services?cat=1#prices">خدماتنا</a><img src="/solar.jpg">';
$dbPages->insert([
    ['id'=>1,'status'=>'published','name'=>'الرئيسية','description'=>'الطاقة النظيفة','content'=>$home],
    ['id'=>2,'status'=>'published','name'=>'خدماتنا','description'=>'','content'=>'<p>أهلا وسهلا</p>'],
    ['id'=>3,'status'=>'draft','name'=>'مسودة','description'=>'','content'=>'secret draft'],
]);
DB::table('slugs')->insert(['id'=>2,'key'=>'services','prefix'=>'','reference_type'=>Page::class,'reference_id'=>2]);
DB::table('slugs_translations')->insert(['slugs_id'=>2,'lang_code'=>'en','key'=>'our-services','prefix'=>'']);
DB::table('pages_translations')->insert(['lang_code'=>'en','pages_id'=>2,'name'=>'Hand-edited services','content'=>'<p>Hand-edited content.</p>']);

$service = new PublishedPageTranslation();
$context = $service->inventory('en');
check($context['source_locale']==='ar' && $context['target_locale']==='en','Infer public Arabic before native languages exist');
check($context['pages_count']===2 && !in_array('secret draft',$context['segments'],true),'Only published pages enter translation');
check(in_array($arabic,$context['segments'],true) && !in_array('Hand-edited content.',$context['segments'],true),'Only missing public English copy goes to provider');
Http::preventStrayRequests();
$requests = [];
Http::fake(['https://builder.test/api/v1/website-design'=>function ($request) use (&$requests) {
    $requests[] = $request->data();
    if ($request['action'] === 'status') {
        return Http::response(['data'=>['action'=>'chat','status'=>'completed','result'=>['proposals'=>[
            ['role'=>'site_translation','target_locale'=>'en'], ['role'=>'settings'],
            ['role'=>'site_translation','target_locale'=>'en','requires_confirmation'=>true],
        ]]]]);
    }
    return Http::response(['data'=>['status'=>'completed']]);
}]);
$client = new DesignSiteClient(['server'=>'https://builder.test','gateway'=>'fixture','domain'=>'tenant.example','token'=>'fixture']);
foreach ([0,1,2] as $index) {
    $client->request(['action'=>'build','proposal_id'=>'parent','proposal_index'=>$index,'site_context'=>['untrusted'=>'ignored']]);
}
check($requests[1]['site_context']['translation_context'] === $context, 'Authenticated translation proposal receives exact text inventory');
check(!isset($requests[3]['site_context']) && !isset($requests[5]['site_context']), 'Unrelated and unconfirmed builds receive no public text snapshot');
$dictionary = ['الرئيسية'=>'Home','الطاقة النظيفة'=>'Clean energy',$arabic=>'Renewable energy solutions across the kingdom.','خدماتنا'=>'Services'];
$values = array_map(fn ($s) => $dictionary[$s] ?? throw new LogicException('Unexpected segment '.$s), $context['segments']);
$plan = ['action'=>'site.translate_published','version'=>1,'source_locale'=>'ar','target_locale'=>'en','revision'=>$context['revision'],'translations'=>$values];

DB::table('languages')->insert([['lang_code'=>'ar','lang_locale'=>'ar','lang_is_default'=>1],['lang_code'=>'en','lang_locale'=>'en','lang_is_default'=>0]]);
rejects(fn () => $service->apply(array_replace($plan,['translations'=>[]])), 'translation_source_changed');
$unsafe = $values;
$unsafe[array_key_first($unsafe)] = '<script>alert(1)</script>';
rejects(fn () => $service->apply(array_replace($plan,['translations'=>$unsafe])), 'invalid_translated_text');
$receipt = $service->apply($plan);
check($receipt['pages_count']===2 && $receipt['translated_segments']===count($values),'Exact applied receipt');
check($dbPages->where('id',1)->value('content')===$home,'Original page unchanged');
$translated = DB::table('pages_translations')->where('pages_id',1)->first();
check($translated->name==='Home' && str_contains($translated->content,'/en/our-services?cat=1#prices') && str_contains($translated->content,'/solar.jpg'),'Page, native translated slug URL and original image');
check(DB::table('pages_translations')->where('pages_id',2)->value('name')==='Hand-edited services','Retain editor translations');
check($service->inventory('en')['segments']===[],'Completed pages need no second provider call');
check($service->apply($plan)['translated_segments']===count($values) && DB::table('pages_translations')->count()===2,'Same plan replays safely');
$dbPages->where('id',1)->update(['content'=>'<p>نص آخر</p>']);
rejects(fn () => $service->apply($plan), 'translation_source_changed');

$installer = new PublishedTranslationInstaller();
Http::preventStrayRequests();
Http::fake(['https://tenant.example/en'=>Http::sequence()->push('<html lang="en"><body>Renewable energy solutions across the kingdom.</body></html>')
    ->push('<html lang="ar"><body>Renewable energy solutions across the kingdom.</body></html>')
    ->push('<html lang="en"><head><title>Home</title></head><body>النص الأصلي</body></html>')]);
$installer->verifyPage($receipt['verify'][0], 'en');
rejects(fn () => $installer->verifyPage($receipt['verify'][0],'en'),'translation_page_locale_mismatch');
rejects(fn () => $installer->verifyPage($receipt['verify'][0],'en'),'translation_page_text_mismatch');
$sliderTag = 'design-0123456789ab-frontend-slider';
shortcode()->register($sliderTag,'Slider',null,fn ()=>'');
shortcode()->register('alphasky-managed-slider','Managed slider',null,fn ()=>'');
shortcode()->setDesignSchema($sliderTag,['kind'=>'content','fields'=>[
    ['name'=>'slides','type'=>'repeater','default'=>[['title'=>'طاقة','text'=>'طاقة نظيفة']],'fields'=>[['name'=>'title','type'=>'text'],['name'=>'text','type'=>'text']]],
]]);
$table = 's_design_0123456789ab_slider_slides';
Schema::create($table,function($t){$t->id();foreach(['title','description','image','button_text','button_url','is_active'] as $field)$t->string($field)->nullable();$t->integer('sort_order');$t->timestamps();});
Schema::create($table.'_translations',function($t)use($table){$t->integer($table.'_id');foreach(['lang_code','title','description','button_text'] as $field)$t->string($field)->nullable();});
$section = '<p>before</p>['.$sliderTag.'][/'.$sliderTag.']<p>after</p>';
$dbPages->where('id',1)->update(['content'=>$section]);
DB::table('pages_translations')->where('pages_id',1)->delete();
$ctx = $service->inventory('en',true);
check($ctx['homepage_slider'] && $ctx['pages_count']===1,'Compound operation inventories one homepage');
$compound = array_replace($plan,['homepage_slider'=>true,'revision'=>$ctx['revision'],'translations'=>array_map(fn($text)=>['طاقة'=>'Energy','طاقة نظيفة'=>'Clean power'][$text]??$text,$ctx['segments'])]);
$receipt=$service->apply($compound);
check($receipt['verify'][0]['managed_slider'] && DB::table($table)->count()===1,'Seeds once and requires managed public section');
check(DB::table($table.'_translations')->value('title')==='Energy','Slide translations are available in the native editor');
foreach ([DB::table('pages')->where('id',1)->value('content'),DB::table('pages_translations')->where('pages_id',1)->value('content')] as $body) {
    check(str_contains($body,'alphasky-managed-slider') && str_starts_with($body,'<p>before</p>') && str_ends_with($body,'<p>after</p>'),'Only the slider is replaced in both languages');
}
$ctx=$service->inventory('en',true);
$service->apply(array_replace($compound,['revision'=>$ctx['revision'],'translations'=>$ctx['segments']]));
check(DB::table($table)->count()===1,'Retry reuses existing slide rows');
echo "Published translation inventory, original language, native rows, localized links, preservation, stale-plan rejection, retries and rendered verification passed.\n";
}
