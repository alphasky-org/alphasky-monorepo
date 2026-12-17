<?php
namespace Alphasky\Base\Supports\WebsiteDesign;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;
use function Illuminate\Support\php_binary;
/** Invoked by the trusted site broker as the tenant Unix user, never by browser-supplied paths. */
final class DesignSiteClient {
 public function __construct(private array $connection) {
  $url=$connection['server']??'';
  if(!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_USER)||parse_url($url,PHP_URL_QUERY)||parse_url($url,PHP_URL_FRAGMENT)||empty($connection['token'])||empty($connection['gateway'])||empty($connection['domain']))throw new RuntimeException('invalid_connection');
 }
 private function http(){return Http::connectTimeout(15)->timeout(1200)->withoutRedirecting()->withHeaders(['X-API-KEY'=>$this->connection['gateway'],'X-Design-Admission'=>$this->connection['admission']??'','X-Design-Time'=>$this->connection['admission_time']??''])->acceptJson();}
 public function request(array $data):array {
  if(($data['action']??'')==='chat'){$data['site_context']=(new DesignUiBlocks())->inventory();$settings=new DesignSettings();$data['site_context']['settings']=$settings->asSiteOwner(fn () => $settings->inventory());$data['site_context']['settings']['public_theme']=ThemeStructure::inventory();$data['site_context']['settings']['site_languages']=SiteLanguages::inventory();
   $links=[];
   foreach(['copyright'=>'theme.options','widgets'=>'widgets.index','menus'=>'menus.index','pages'=>'pages.index'] as $key=>$route){
    if(\Illuminate\Support\Facades\Route::has($route))$links[$key]=route($route,[],false);
   }
   if(\Illuminate\Support\Facades\Route::has('pages.edit'))foreach($data['site_context']['pages'] as $page)$links['page_'.$page['id']]=route('pages.edit',$page['id'],false);
   $routes=\Illuminate\Support\Facades\Route::getRoutes();
   $prefix=trim(\Alphasky\Base\Facades\BaseHelper::getAdminPrefix(),'/').'/';
   foreach($routes as $route){
    $name=$route->getName();
    if(!is_string($name)||!str_starts_with($route->uri(),$prefix)||!in_array('GET',$route->methods(),true)||$route->parameterNames())continue;
    if(!preg_match('/^(?:[a-z0-9_-]+\.)+(?:index|create|settings)$/D',$name))continue;
    $links['screen.'. $name]=route($name,[],false);
   }
   foreach($data['site_context']['pages'] as $page){
    if($page['homepage'] && \Illuminate\Support\Facades\Route::has('pages.visual-builder') && setting('enable_page_visual_builder',true))
      $links['home_builder']=route('pages.visual-builder',$page['id'],false);
   }
   $data['site_context']['settings']['admin_links']=$links;
  }
  if (($data['action'] ?? '') === 'build' && isset($data['proposal_id'], $data['proposal_index'])) {
   unset($data['site_context']);
   // Only the authenticated parent proposal can authorize collecting the site's public text.
   $parent = $this->request(['action'=>'status','operation_id'=>$data['proposal_id']]);
   $proposal = $parent['result']['proposals'][$data['proposal_index']] ?? [];
   if (($parent['status'] ?? '') === 'completed' && ($parent['action'] ?? '') === 'chat'
       && (($proposal['requires_confirmation'] ?? true) === false || ($data['confirmed'] ?? false) === true)) {
    $role=$proposal['role']??'';
    $roadmap=($parent['result']['roadmap_version']??null)===1;
    if ($roadmap && in_array($role,['point_pages','point_blocks','point_design','point_settings','point_storefront'],true)) {
     $data['site_context']=(new DesignUiBlocks())->inventory();
     $settings=new DesignSettings();
     $data['site_context']['settings']=$settings->asSiteOwner(fn () => $settings->inventory());
     $data['site_context']['settings']['public_theme']=ThemeStructure::inventory();
     $data['site_context']['settings']['site_languages']=SiteLanguages::inventory();
    }
    if ($role==='site_translation' || ($roadmap && $role==='point_translation')) {
     $target=$proposal['target_locale']??'';
     if (!is_string($target) || $target==='') throw new RuntimeException('missing_translation_target');
     $data['site_context'] = ['version'=>1,'pages'=>[],'blocks'=>[],
         'translation_context'=>(new PublishedPageTranslation())->inventory($target, ($proposal['scope'] ?? '') === 'homepage_and_managed_slider')];
    }
   }
  }
  $r=$this->http()->post(rtrim($this->connection['server'],'/').'/api/v1/website-design',array_merge($data,['domain'=>$this->connection['domain'],'alphasky_key'=>$this->connection['token']]));
  if(!$r->successful()||!is_array($r->json('data')))throw new RuntimeException('central_design_unavailable');return $r->json('data');
 }
 public function run(array $request):array {
  $operation=$this->request($request);
  if(($operation['status']??'')!=='artifact_ready')return $operation;
  $result=$operation['result'];
  if (isset($result['translation_plan'])) {
   try {
    $receipt = (new PublishedTranslationInstaller())->execute($result, function (string $path): string {
     $response=$this->http()->post(rtrim($this->connection['server'],'/').$path,['domain'=>$this->connection['domain'],'alphasky_key'=>$this->connection['token']]);
     if (!$response->successful()) throw new RuntimeException('catalog_download_failed');
     return $response->body();
    });
   } catch (\Throwable $error) {
    report($error);
    return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>false]);
   }
   return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>true,'settings_result'=>['translation'=>$receipt]]);
  }
  if (in_array($result['settings_plan']['action'] ?? '', ['site.inspect', 'settings.read', 'module.describe', 'page.create_draft', 'settings.operation'], true)) {
   try {
    foreach (['brand', 'package', 'dependency_packages', 'page_blocks', 'homepage_shortcode', 'catalog_only'] as $mutation) {
     if (!empty($result[$mutation])) throw new RuntimeException('invalid_settings_artifact');
    }
    $execution = (new DesignSettings())->apply($operation['id'], $result['settings_plan']);
   } catch (\Throwable $error) {
    report($error);
    return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>false]);
   }

   if ($result['settings_plan']['action'] === 'settings.operation') {
    // Keep the preview, actor-bound claim and download on the owner's route. The generator only gets the status.
    $report = $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>true]);
    $observation = $execution['observation'];
    $lines = [];
    foreach ($observation as $key => $value) {
        if ($key === 'claim_id' || $key === 'segments') continue;
        $lines[] = $key.' — '.(is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $report['result']['site_operation_details'] = mb_substr(implode("\n", $lines), 0, 20000);
    return $report;
   }
   return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>true,'settings_result'=>$execution['observation']]);
  }
  if(isset($result['brand'])){(new DesignPublisher())->brand($request['brand']);return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>true]);}
  try{
   if(!empty($result['dependency_packages']))(new DesignCatalogInstaller())->install($result['dependency_packages'],function(string $path):string{
    $response=$this->http()->post(rtrim($this->connection['server'],'/').$path,['domain'=>$this->connection['domain'],'alphasky_key'=>$this->connection['token']]);
    if(!$response->successful())throw new RuntimeException('catalog_download_failed');return $response->body();
   });
   if(isset($result['package']))$this->install($result['module_name'],$result['package']);
   elseif(empty($result['settings_plan'])&&empty($result['page_blocks'])&&(empty($result['catalog_only'])||empty($result['dependency_packages'])))throw new RuntimeException('invalid_design_artifact');
   if(!empty($result['settings_plan']))$this->applySettings($operation['id'],$result['settings_plan']);
   if(!empty($result['homepage_shortcode']))(new DesignPublisher())->homepage($result['module_name'],$result['homepage_shortcode'],$result['homepage_sections']??[]);
   $publication=!empty($result['page_blocks'])?$this->publishBlocks($operation['id'],$result['page_blocks']):null;
   $this->refreshPublishedContent();
   FooterContactCheck::verify($result['module_name'] ?? '');
   if($publication)(new DesignUiBlocks())->verify($publication);
   $url=rtrim((string)config('app.url'),'/').'/';
   if(isset($result['homepage_verification']['revision']))$url.='?runure_design_revision='.rawurlencode($result['homepage_verification']['revision']);
   $check=$this->publishedHomepage($url, static function (): array {
       if (!is_plugin_active('language') || !\Illuminate\Support\Facades\Schema::hasTable('languages')) return [];
       return \Illuminate\Support\Facades\DB::table('languages')->pluck('lang_locale')->all();
   });
   if(!$check->successful()||(!empty($result['homepage_shortcode'])&&!str_contains($check->body(),'data-design-home')))throw new RuntimeException('site_verification_failed');
   if(($result['role']??'')==='public_theme'&&!str_contains($check->body(),'/'.$result['module_name'].'/design.css'))throw new RuntimeException('site_verification_failed');
   if(!empty($result['homepage_shortcode']))$this->verifyHomepage($check->body(),$result['homepage_verification']??null);
   return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>true]);
  }catch(\Throwable $e){report($e);return $this->request(['action'=>'report','operation_id'=>$operation['id'],'success'=>false]);}
 }
 /** Accept one native locale redirect only. Never send the verification request to an arbitrary Location. */
 private function publishedHomepage(string $url, callable $locales): \Illuminate\Http\Client\Response
 {
     $fetch=static fn(string $target)=>Http::connectTimeout(10)->timeout(30)->withoutRedirecting()
         ->withHeaders(['Cache-Control'=>'no-cache'])->get($target);
     $response=$fetch($url);
     if ($response->status()!==302) return $response;
     $location=$response->header('Location');
     [$base,$query]=array_pad(explode('?',$url,2),2,null);
     $suffix=$query===null?'':'?'.$query;
     foreach ($locales() as $locale) {
         if (!is_string($locale) || !preg_match('/^[a-zA-Z]{2,8}(?:[-_][a-zA-Z0-9]{1,8})*$/D',$locale)) continue;
         $target=rtrim($base,'/').'/'.$locale;
         $path=parse_url($target,PHP_URL_PATH);
         foreach ([$target,$path] as $allowed) {
             if ($location===$allowed || $location===$allowed.$suffix) return $fetch($target.$suffix);
         }
     }
     return $response;
 }
 private function applySettings(string $operation,array $plan):array {
  // Reboot after activating dependencies so their service providers are registered.
  $code='require getcwd()."/vendor/autoload.php";$app=require getcwd()."/bootstrap/app.php";$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);echo json_encode((new Alphasky\\Base\\Supports\\WebsiteDesign\\DesignSettings())->apply($input["operation"],$input["plan"]),JSON_THROW_ON_ERROR);';
  $process=new Process([php_binary(),'-r',$code],base_path(),null,json_encode(['operation'=>$operation,'plan'=>$plan],JSON_THROW_ON_ERROR),900);
  $process->run();$result=json_decode($process->getOutput(),true);
  if(!$process->isSuccessful()||!is_array($result)||($result['verified']??false)!==true)throw new RuntimeException('settings_execution_failed');
  return $result;
 }
 private function publishBlocks(string $operation,array $plan):array {
  // Reboot the tenant after installing a module so newly registered shortcodes are visible.
  $code='require getcwd()."/vendor/autoload.php";$app=require getcwd()."/bootstrap/app.php";$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);echo json_encode((new Alphasky\\Base\\Supports\\WebsiteDesign\\DesignUiBlocks())->apply($input["operation"],$input["plan"]),JSON_THROW_ON_ERROR);';
  $process=new Process([php_binary(),'-r',$code],base_path(),null,json_encode(['operation'=>$operation,'plan'=>$plan],JSON_THROW_ON_ERROR),120);
  $process->run();$result=json_decode($process->getOutput(),true);
  if(!$process->isSuccessful()||!is_array($result)||empty($result['url']))throw new RuntimeException('ui_publication_failed: '.mb_substr($process->getErrorOutput(),0,1000));
  return $result;
 }
 private function refreshPublishedContent():void {
  // A successful file install can still serve cached shortcode HTML or compiled views.
  foreach(['view:clear','cache:clear']as$command){
   $process=new Process([php_binary(),base_path('artisan'),$command],base_path(),null,null,120);
   $process->run();
   if(!$process->isSuccessful())throw new RuntimeException('site_cache_refresh_failed');
  }
 }
 private function verifyHomepage(string $html,?array $expected):void {
  if($expected===null)return; // Historical artifacts predate rendered acceptance checks.
  $revision=$expected['revision']??'';
  if(!is_string($revision)||!preg_match('/^[a-f0-9]{64}$/D',$revision)||!in_array($expected['layout']??null,['classic','modern'],true))throw new RuntimeException('invalid_homepage_verification');
  $previous=libxml_use_internal_errors(true);
  try{$doc=new \DOMDocument();$doc->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET);$xpath=new \DOMXPath($doc);
   $nodes=$xpath->query('//*[@data-design-home and @data-design-revision="'.$revision.'"]');
   if(empty($expected['sections'])){if($nodes->length!==1||$nodes->item(0)->getAttribute('data-layout')!==$expected['layout'])throw new RuntimeException('site_verification_failed');}
   else{$seen=[];if($nodes->length<1||$nodes->length>count($expected['sections']))throw new RuntimeException('site_verification_failed');foreach($nodes as $node){$section=$node->getAttribute('data-design-section');if(!in_array($section,$expected['sections'],true)||in_array($section,$seen,true)||$node->getAttribute('data-layout')!==$expected['layout'])throw new RuntimeException('site_verification_failed');$seen[]=$section;}}
   if(($expected['map_query']??null)!==null){
    if(!is_string($expected['map_query'])||trim($expected['map_query'])==='')throw new RuntimeException('invalid_homepage_verification');
    $url='https://www.google.com/maps?q='.rawurlencode($expected['map_query']).'&output=embed';$found=false;
    foreach($nodes as $node)foreach($node->getElementsByTagName('iframe')as$frame)if($frame->getAttribute('src')===$url)$found=true;
    if(!$found)throw new RuntimeException('site_verification_failed');
   }
  }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
 }
 private function preparePluginDirectory():void {
  foreach([base_path('platform'),base_path('platform/plugins')]as$directory){if(is_link($directory))throw new RuntimeException('unsafe_plugin_directory');if(!is_dir($directory)&&!mkdir($directory,0755))throw new RuntimeException('plugin_directory_unavailable');}
 }
 public function install(string $module,array $package):void {
  $themePackage = ($package['presentation_only'] ?? null) === true && preg_match('/^site_design_[a-f0-9]{20}$/D', $module);
  if((!$themePackage && !preg_match('/^design_[a-f0-9]{12}_[a-z][a-z0-9_]{0,39}$/D',$module))||!preg_match('/^[a-f0-9]{64}$/D',$package['sha256']??'')||!preg_match('#^/api/v1/plugin-package/[0-9]+\?[^\r\n]+$#D',$package['path']??''))throw new RuntimeException('invalid_release');
  $root=storage_path('app/private/website-design');if(!is_dir($root))mkdir($root,0700,true);
  $lock=fopen($root.'/install.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('install_locked');
  try{
   $receipt=$root.'/'.$module.'.json';$saved=is_file($receipt)?json_decode(file_get_contents($receipt),true):[];
   if(($saved['status']??'')==='applying')throw new RuntimeException('install_requires_reconciliation');
   if(($saved['sha256']??'')===$package['sha256']&&($saved['status']??'')==='installed')return;
   $response=$this->http()->post(rtrim($this->connection['server'],'/').$package['path'],['domain'=>$this->connection['domain'],'alphasky_key'=>$this->connection['token']]);
   $bytes=$response->body();if(!$response->successful()||strlen($bytes)>25000000||!hash_equals($package['sha256'],hash('sha256',$bytes)))throw new RuntimeException('release_hash_mismatch');
   $zipPath=$root.'/'.$package['sha256'].'.zip';file_put_contents($zipPath,$bytes,LOCK_EX);chmod($zipPath,0600);
   $zip=new \ZipArchive();if($zip->open($zipPath)!==true)throw new RuntimeException('invalid_archive');
   $total=0;for($i=0;$i<$zip->numFiles;$i++){$entry=$zip->statIndex($i);$name=str_replace('\\','/',$entry['name']);$zip->getExternalAttributesIndex($i,$os,$attr);$total+=$entry['size'];if($total>100000000||$zip->numFiles>5000||str_starts_with($name,'/')||preg_match('#(^|/)\.\.?(/|$)|^[a-z]:|\x00#i',$name)||(($attr>>16)&0170000)===0120000)throw new RuntimeException('unsafe_archive');}
   $this->preparePluginDirectory();
   $target=base_path('platform/plugins/'.$module);if(is_link($target))throw new RuntimeException('unsafe_target');
   $stage=$root.'/stage-'.bin2hex(random_bytes(8));mkdir($stage,0700);if(!$zip->extractTo($stage))throw new RuntimeException('extract_failed');$zip->close();
   $plugin=json_decode((string)@file_get_contents($stage.'/plugin.json'),true);if(!is_array($plugin))throw new RuntimeException('invalid_plugin');
   $previousPlugins=get_active_plugins();$backup=is_dir($target)?$root.'/backup-'.$module.'-'.date('YmdHis').'-'.bin2hex(random_bytes(4)):null;
   file_put_contents($receipt,json_encode(['status'=>'applying','sha256'=>$package['sha256'],'backup'=>$backup]),LOCK_EX);
   $movedOld=false;$movedNew=false;
   if($backup){if(!rename($target,$backup))throw new RuntimeException('backup_failed');$movedOld=true;}
   chmod($stage,0755);if(!rename($stage,$target))throw new RuntimeException('install_move_failed');$movedNew=true;
   foreach([...(in_array($module,$previousPlugins,true)?[]:[['cms:plugin:activate',$module]]),['migrate','--force','--path=platform/plugins/'.$module.'/database/migrations'],['cms:publish:assets']]as$args){if($args[0]==='migrate'&&!is_dir($target.'/database/migrations'))continue;$p=new Process(array_merge([php_binary(),base_path('artisan')],$args),base_path(),null,null,300);$p->run();if(!$p->isSuccessful())throw new RuntimeException('plugin_apply_failed');}
   file_put_contents($receipt,json_encode(['status'=>'installed','sha256'=>$package['sha256'],'release_id'=>$package['release_id']??null]),LOCK_EX);unlink($zipPath);
  }catch(\Throwable $error){
   if(isset($previousPlugins,$target)){if(($movedNew??false)&&is_dir($target))rename($target,$root.'/failed-'.$module.'-'.bin2hex(random_bytes(8)));if(($movedOld??false)&&$backup&&is_dir($backup))rename($backup,$target);\Alphasky\Setting\Facades\Setting::forceSet('activated_plugins',json_encode($previousPlugins))->save();app(\Alphasky\PluginManagement\Services\PluginService::class)->clearCache();file_put_contents($receipt,json_encode(['status'=>'failed','sha256'=>$package['sha256'],'backup'=>$backup]),LOCK_EX);}
   throw $error;
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
}
