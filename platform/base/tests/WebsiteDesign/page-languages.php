<?php
use Alphasky\Base\Supports\WebsiteDesign\SiteControlPanel;
use Illuminate\Support\Facades\DB;
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment(['testing','local']) || getenv('TEST_DISPOSABLE_CMS') !== 'yes') exit(1);
function checkPage(bool $condition,string $name): void {
    if (!$condition) throw new RuntimeException($name);
    echo "$name OK\n";
}
$panel = new SiteControlPanel();
$list = $panel->execute(['action'=>'pages']);
$target = $list['languages'][1]['code'];
$dashboard = $panel->execute(['action'=>'dashboard']);
checkPage(isset($dashboard['directories']['themes'][0]), 'native themes');
DB::beginTransaction();
try {
    $id=DB::table('pages')->insertGetId(['name'=>'Base','description'=>'Intro','content'=>'<p>Base</p>','status'=>'draft','created_at'=>now(),'updated_at'=>now()]);
    $read=fn($lang)=>$panel->execute(['action'=>'page','id'=>$id,'page_language'=>$lang]);
    $base=$read(null);
    $save=['action'=>'save_page','id'=>$id,'name'=>'Base','slug'=>'sample-'.uniqid(),'version'=>$base['version'],'edits'=>[],'order'=>[],'page_changes'=>['image'=>'sample.jpg']];
    $base=$panel->execute($save);
    $other=$read($target);
    checkPage($other['missing'] && $other['version']!==$base['version'],'locale revision');
    $save['page_language']=$target;
    $save['page_changes']=['description'=>'Translated'];
    $save['version']=$other['version'];
    $save['sections']=[['index'=>0,'values'=>['text'=>'Second']]];
    $save['name']='Translation';
    $other=$panel->execute($save);
    checkPage(!$other['missing'] && $read($target)['content']==='<p>Second</p>','translated text');
    checkPage($read(null)['version']===$base['version'] && $base['form']['values']['image']==='sample.jpg','unchanged base and shared image');
    try {$panel->execute($save);throw new LogicException('stale write');}
    catch(RuntimeException $e){checkPage($e->getMessage()==='page_changed','stale write rejected');}
    try {$read('not-enabled');throw new LogicException('language');}
    catch(RuntimeException $e){checkPage($e->getMessage()==='invalid_page_language','invalid language rejected');}
} finally { DB::rollBack(); }
