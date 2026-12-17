<?php
namespace Alphasky\Base\Supports\WebsiteDesign;
use Illuminate\Support\Facades\Http;
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require dirname(__DIR__,2).'/src/Supports/WebsiteDesign/DesignSiteClient.php';
class DesignUiBlocks {function inventory(){return ['version'=>1,'pages'=>[],'blocks'=>[]];}}
class DesignSettings {
 function asSiteOwner($fn){return $fn();}
 function inventory(){return ['groups'=>['fresh']];}
}
class ThemeStructure {static function inventory(){return [];}}
class SiteLanguages extends ThemeStructure {}
class PublishedPageTranslation {function inventory($target,$slider){return compact('target','slider');}}
Http::preventStrayRequests();
$client=new DesignSiteClient(['server'=>'https://builder.example','gateway'=>'test','token'=>'test','domain'=>'tenant.example']);
Http::fake(function($request)use(&$proposal){
 if($request['action']==='status')return Http::response(['data'=>['action'=>'chat','status'=>'completed','result'=>['roadmap_version'=>1,'proposals'=>[$proposal]]]]);
 return Http::response(['data'=>$request['site_context']??[]]);
});
$build=['action'=>'build','proposal_id'=>'test','proposal_index'=>0,'site_context'=>['caller'=>true]];
$proposal=['role'=>'point_settings','requires_confirmation'=>true];
if($client->request($build)!==[])throw new \Exception('unconfirmed');
$context=$client->request($build+['confirmed'=>true]);
if(isset($context['caller'])||$context['settings']['groups']!==['fresh'])throw new \Exception('inventory');
$proposal=['role'=>'point_translation','requires_confirmation'=>false,'target_locale'=>'en'];
if($client->request($build)['translation_context']['target']!=='en')throw new \Exception('translation');
echo "Passed roadmap context checks.\n";
