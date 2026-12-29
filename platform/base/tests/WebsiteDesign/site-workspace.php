<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || getenv('TEST_DISPOSABLE_CMS') !== 'yes') exit(1);
$panel=new Alphasky\Base\Supports\WebsiteDesign\SiteControlPanel();
use Alphasky\Base\Supports\WebsiteDesign\{DashboardEntry,SitePageWorkspace};
use Alphasky\Page\Models\Page;
function ok($b,$m){if(!$b)throw new Exception("failed $m");echo "$m OK\n";}
$read=fn($id)=>$panel->execute(['action'=>'page','id'=>$id]);
$ls=fn()=>$panel->execute(['action'=>'pages']);
$go=fn($data)=>$panel->execute(['action'=>'save_page']+$data);
DB::beginTransaction();
try{
$id=DB::table('pages')->insertGetId(['name'=>'Test','content'=>'<h2>Title</h2><p>Example</p>','status'=>'draft','created_at'=>now(),'updated_at'=>now()]);
$p=$read($id);ok(count($p['sections'])===2,'sections');
$l=$ls();$new=$go(['page_action'=>'status','id'=>$id,'status'=>'published','version'=>$l['list_version']]);ok($read($id)['form']['values']['status']==='published','publish');
try{$go(['page_action'=>'delete','id'=>$id,'confirmed'=>true,'version'=>$l['list_version']]);throw new Exception('stale');}catch(RuntimeException $e){ok($e->getMessage()==='page_changed','conflict');}
$p=$read($id);
$r=$go(['id'=>$id,'name'=>'Demo','slug'=>'temporary-test-'.time(),'order'=>[],'edits'=>[],'version'=>$p['version'],'page_changes'=>['description'=>'Test'],'sections'=>[['index'=>1,'values'=>['text'=>'<script>[demo]']],['index'=>0,'values'=>['text'=>'Title']],['name'=>'text-h3','values'=>['text'=>'Three']]]]);
ok(str_contains($r['content'],'&lt;script&gt;&#91;demo&#93;')&&str_ends_with($r['content'],'<h3>Three</h3>'),'safe edit and insert');
$l=$ls();$order=array_reverse(array_column($l['pages'],'id'));$sorted=$go(['page_action'=>'order','version'=>$l['list_version'],'order'=>$order]);ok(array_column($sorted['pages'],'id')===$order,'reorder');
$deleted=$go(['page_action'=>'delete','confirmed'=>true,'id'=>$id,'version'=>$sorted['list_version']]);ok(!in_array($id,array_column($deleted['pages'],'id')),'delete');
}finally{DB::rollBack();Cache::flush();}
$s=$panel->execute(['action'=>'dashboard','prefetch'=>true]);
$r=$panel->execute(['action'=>'dashboard','prefetch'=>true,'digests'=>$s['digests']]);echo 'delta '.json_encode(array_keys($r['changed']))."\n";
// Store installations replace the page counter with their own report counters.
$key=is_plugin_active('ecommerce') ? 'widget_ecommerce_revenue' : 'widget_total_pages';
$expected=is_plugin_active('ecommerce') ? route('ecommerce.report.index') : route('pages.index');
$entry=$panel->execute(['action'=>'dashboard','open_widget'=>'dashboard.index']);
[$directOwner,$home]=DashboardEntry::consume(parse_url($entry['entry_url'],PHP_URL_FRAGMENT));
ok($directOwner->isSuperUser() && $home===route('dashboard.index'),'owner dashboard independent of visible widgets');
$t=DashboardEntry::issue($key);$token=parse_url($t['entry_url'],PHP_URL_FRAGMENT);
[$owner,$url]=DashboardEntry::consume($token);
ok($url===$expected,'target');
try{DashboardEntry::consume($token);throw new Exception('replay');}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){ok($e->getStatusCode()===403,'one use');}
