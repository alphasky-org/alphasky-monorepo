<?php
use Alphasky\Theme\Studio\{DesignStudio, ReferencePalette};
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

$host=realpath($argv[1]);
require $host.'/vendor/autoload.php';
require_once dirname(__DIR__).'/src/Studio/DesignStudio.php';
require_once dirname(__DIR__).'/src/Studio/ReferencePalette.php';
$app=require $host.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$storage=sys_get_temp_dir().'/studio-'.bin2hex(random_bytes(7));
mkdir($storage,0700);
$app->useStoragePath($storage);
function checkStudio(bool $test): void {
    if (!$test) throw new RuntimeException('Studio test failed on '.debug_backtrace()[0]['line']);
}
function denied(int $code, callable $fn): void {
    try { $fn(); } catch (HttpException $e) { checkStudio($code===$e->getStatusCode()); return; }
    throw new RuntimeException('Expected refusal '.$code);
}
try {
    $studio=new DesignStudio;
    $load=['action'=>'load'];
    $a='h2-deadbeef-0';
    $doc=['version'=>1,'order'=>[],'elements'=>[$a=>['text'=>'العنوان','fontSize'=>30,'color'=>'#060606']]];
    $other=['version'=>1,'order'=>['section-1200abcd-0','section-a0112233-1'],'elements'=>['article-00000000-0'=>['paddingBlock'=>0,'borderRadius'=>14]]];
    foreach (['/admin/options','/../app','//partner','/api/session','/test?private'] as $path) denied(422,fn()=>$studio->path($path));
    foreach ([['color'=>'url(example)'],['fontSize'=>110],['text'=>''],['script'=>'1']] as $invalid) {
        $bad=$doc; $bad['elements'][$a]=$invalid;
        denied(422,fn()=>DesignStudio::validate($bad));
    }
    $save=['action'=>'save','head'=>0,'document'=>$doc];
    $studio->handle('/en',2,['action'=>'save','head'=>0,'document'=>$other]);
    $saved=$studio->handle('/en',1,$save);
    checkStudio($studio->live('/en')===null && $studio->handle('/en',1,$load)['draft']===$saved['draft']);
    checkStudio($studio->handle('/en',3,$load)['draft']===null);
    denied(409,fn()=>$studio->handle('/en',1,$save));
    $token=$saved['draft']['token'];
    $share=$studio->handle('/en',1,['action'=>'share','head'=>0,'token'=>$token]);
    $id=basename(parse_url($share['url'],PHP_URL_PATH));
    checkStudio($studio->shared('/en',$id)===$doc);
    denied(410,fn()=>$studio->shared('/ar',$id));
    $publish=['action'=>'publish','head'=>0,'token'=>$token];
    denied(422,fn()=>$studio->handle('/en',1,$publish));
    denied(409,fn()=>$studio->handle('/en',2,$publish+['confirmed'=>true]));
    $studio->handle('/en',1,$publish+['confirmed'=>true]);
    denied(410,fn()=>$studio->shared('/en',$id));
    denied(409,fn()=>$studio->handle('/en',1,$publish+['confirmed'=>true]));
    checkStudio($studio->live('/en')['document']===$doc && $studio->live('/ar')===null);
    $restored=$studio->handle('/en',1,['action'=>'restore','head'=>1,'target'=>0,'confirmed'=>true]);
    checkStudio($restored['head']===2 && $studio->live('/en')['document']===DesignStudio::EMPTY);
    $ar=$studio->handle('/ar',1,['action'=>'save','head'=>0,'document'=>$other]);
    $studio->handle('/ar',1,['action'=>'discard','head'=>0,'token'=>$ar['draft']['token']]);
    checkStudio($studio->live('/ar')===null && $studio->handle('/ar',1,$load)['draft']===null);
    $palette=new ReferencePalette;
    $signals=$palette->signals('<style>main{background:#fff;border-radius:4px;color:#121315}</style><script>#ff0000</script>');
    checkStudio($signals['colors']===['#ffffff','#121315'] && $signals['rounded']);
    denied(422,fn()=>$palette->inspect('http://localhost/'));
    denied(422,fn()=>$palette->inspect('https://127.0.0.1/'));
    denied(403,fn()=>(new \Alphasky\Theme\Http\Controllers\DesignStudioController)->index(Request::create('/')));
    if (isset($argv[2])) {
        $path = view()->getFinder()->find('packages/theme::studio.editor');
        $tpl = preg_replace('/^@(extends|section|stop).*$/m','',file_get_contents($path));
        foreach (['ar','en'] as $language) {
            $app->setLocale($language);
            $dir = $language==='ar'?'rtl':'ltr';
            $body = Illuminate\Support\Facades\Blade::render($tpl,[],true);
            file_put_contents($argv[2].'/'.$language.'editor.html', '<!doctype html><html dir="'.$dir.'" lang="'.$language.'"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/core.css"><body>'.$body);
        }
    }
    echo "Studio state, conflicts, history, permissions, sharing, references OK\n";
} finally {
    (new Illuminate\Filesystem\Filesystem)->deleteDirectory($storage);
}
