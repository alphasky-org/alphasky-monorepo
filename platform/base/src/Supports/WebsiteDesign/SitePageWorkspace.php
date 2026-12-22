<?php
namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\Page\Models\Page;
use Illuminate\Support\Facades\{Cache,DB,Validator};
use RuntimeException;

/** Native page records and registered blocks, never user supplied HTML. */
final class SitePageWorkspace
{
    private const ORDER = 'site_control_page_order';
    private const TEXT = ['p'=>'Paragraph','h2'=>'Heading','h3'=>'Subheading','blockquote'=>'Quote'];

    public static function listing(): array
    {
        $ids=json_decode((string)setting(self::ORDER,'[]'),true) ?: [];
        $rank=array_flip($ids);
        $home=(int)theme_option('homepage_id');
        $pages=Page::query()->orderBy('id')->get(['id','name','status','updated_at'])
            ->sortBy(fn($p)=>$rank[$p->id]??PHP_INT_MAX)->values()
            ->map(fn($p)=>['id'=>(int)$p->id,'name'=>$p->name,'status'=>$p->getRawOriginal('status'),
                'homepage'=>(int)$p->id===$home,'updated_at'=>$p->getRawOriginal('updated_at')])->all();
        return ['languages'=>PageLocales::options(),'pages'=>$pages,'list_version'=>hash('sha256',json_encode($pages,JSON_THROW_ON_ERROR))];
    }

    public static function change(array $input): array
    {
        Validator::make($input,['page_action'=>'required|in:order,status,delete','version'=>'required|string|size:64',
            'id'=>'required_unless:page_action,order|integer|min:1','order'=>'required_if:page_action,order|array|list',
            'order.*'=>'integer|distinct|min:1','status'=>'required_if:page_action,status|in:draft,published',
            'confirmed'=>'accepted_if:page_action,delete'])->validate();
        DB::transaction(function()use($input){
            Page::query()->orderBy('id')->lockForUpdate()->pluck('id');
            $list=self::listing();
            if(!hash_equals($list['list_version'],$input['version']))throw new RuntimeException('page_changed');
            if($input['page_action']==='order'){
                $ids=array_map('intval',$input['order']); $expected=array_column($list['pages'],'id');
                if(count($ids)!==count($expected)||array_diff($expected,$ids))throw new RuntimeException('invalid_block_fields');
                setting()->set(self::ORDER,json_encode($ids,JSON_THROW_ON_ERROR))->save();
                return;
            }
            $p=Page::query()->findOrFail($input['id']);
            if((int)$p->id===(int)theme_option('homepage_id') && ($input['status']??null)!=='published')throw new RuntimeException('page_changed');
            if($input['page_action']==='delete'){
                if((int)$p->id===(int)theme_option('homepage_id'))throw new RuntimeException('page_changed');
                if(!$p->delete())throw new RuntimeException('page_changed');
            }else{
                $p->status=$input['status'];
                $p->saveOrFail();
            }
        });
        Cache::flush();
        return self::listing();
    }

    private static function textField(string $name='text',string $label='Text'):array
    {
        return ['name'=>$name,'label'=>$label,'type'=>'textarea'];
    }

    public static function catalog():array
    {
        $items=[];
        foreach(self::TEXT as $tag=>$label)$items[]=['name'=>'text-'.$tag,'title'=>$label,'fields'=>[self::textField()]];
        foreach(shortcode()->getAll() as $name=>$info){
            $schema=$info['design_schema']??[];
            if(($schema['kind']??'')==='content')$fields=$schema['fields'];
            elseif(in_array($name,['google-map','youtube-video'],true))$fields=[self::textField('content',$name==='google-map'?'Address':'YouTube URL')];
            elseif(in_array($name,['contact-form','blog-posts','recent-posts','featured-posts','featured-categories-posts'],true)
                || ($schema['kind']??'')==='public_data' || preg_match('/^design-[a-z0-9-]+$/D',$name))$fields=[];
            else continue;
            $items[]=['name'=>$name,'title'=>strip_tags((string)($info['name']??$name)),'fields'=>$fields];
        }
        return $items;
    }

    public static function parts(string $content):array
    {
        $out=[];
        foreach(SiteControlPanel::chunks($content) as $index=>$chunk){
            if(isset($chunk['name'])){$out[]=['block'=>$index]+$chunk;continue;}
            $raw=$chunk['raw'];
            // Split only complete simple fragments. Preserve complex markup as a unit.
            $pattern='~<(p|h[23]|blockquote)>([^<>]*)</\\1>~iu';
            if(trim(preg_replace($pattern,'',$raw))===''){
                preg_match_all($pattern,$raw,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
                $pos=0;
                foreach($matches as $m){
                    $end=$m[0][1]+strlen($m[0][0]);
                    $out[]=['raw'=>substr($raw,$pos,$end-$pos),'tag'=>strtolower($m[1][0]),'text'=>html_entity_decode($m[2][0],ENT_QUOTES|ENT_HTML5,'UTF-8')];
                    $pos=$end;
                }
                if($pos<strlen($raw))$out[]=['raw'=>substr($raw,$pos),'space'=>true];
            }elseif(!str_contains($raw,'<')&&!str_contains($raw,'[')){
                $out[]=['raw'=>$raw,'tag'=>'p','text'=>html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8')];
            }else $out[]=['raw'=>$raw,'fixed'=>true];
        }
        return $out;
    }

    public static function editor(string $content,array $blocks):array
    {
        $rows=[];$byId=array_column($blocks,null,'index');
        foreach(self::parts($content) as $i=>$part){
            if(isset($part['space']))continue;
            if(isset($part['block']))$row=['source'=>$part['block']]+$byId[$part['block']];
            elseif(isset($part['tag']))$row=['name'=>'text-'.$part['tag'],'title'=>self::TEXT[$part['tag']],
                'fields'=>[self::textField()],'values'=>['text'=>$part['text']]];
            else $row=['name'=>'protected','title'=>mb_substr(trim(strip_tags($part['raw'])),0,110)?:'Layout','fields'=>[],'values'=>[],'fixed'=>true];
            $row['index']=$i;
            $rows[]=$row;
        }
        return ['editor_version'=>1,'sections'=>$rows,'catalog'=>self::catalog()];
    }

    public static function compose(string $original,array $sections,array $rendered):string
    {
        if(!array_is_list($sections)||count($sections)>500)throw new RuntimeException('invalid_block_fields');
        $catalog=array_column(self::catalog(),null,'name');$parts=self::parts($original);
        $seen=[];$out='';$fixed=[];
        foreach($parts as $i=>$part){
            if(!isset($part['space']))continue;
            if($i===0)$out.=$part['raw'];
            elseif(isset($parts[$i-1]['block']))$rendered[$parts[$i-1]['block']].=$part['raw'];
            else $parts[$i-1]['raw'].=$part['raw'];
        }
        foreach($parts as $i=>$part)if(isset($part['fixed']))$fixed[]=$i;
        foreach($sections as $s){
            if(!is_array($s))throw new RuntimeException('invalid_block_fields');
            $id=$s['index']??null;
            $v=$s['values']??[];
            if(!is_array($v))throw new RuntimeException('invalid_block_fields');
            if($id!==null){
                if(!is_int($id)||!isset($parts[$id])||isset($seen[$id])||isset($parts[$id]['space']))throw new RuntimeException('invalid_block_fields');
                $seen[$id]=true;$part=$parts[$id];
                if(isset($part['block'])){$out.=$rendered[$part['block']];continue;}
                if(isset($part['fixed'])){if(array_shift($fixed)!==$id)throw new RuntimeException('invalid_block_fields');$out.=$part['raw'];continue;}
                $name='text-'.$part['tag'];
                if(($v['text']??null)===$part['text']){$out.=$part['raw'];continue;}
            }else $name=$s['name']??'';
            if(!isset($catalog[$name]))throw new RuntimeException('invalid_block_fields');
            if(str_starts_with($name,'text-')){
                $tag=substr($name,5);
                if(!isset(self::TEXT[$tag])||!is_string($v['text']??null)||mb_strlen($v['text'])>50000)throw new RuntimeException('invalid_block_fields');
                $safe=strtr(e($v['text']),['['=>'&#91;',']'=>'&#93;']);
                $out.="<{$tag}>{$safe}</{$tag}>";
            }elseif(in_array($name,['google-map','youtube-video'],true)){
                $out.=(new DesignUiBlocks())->block(['name'=>$name,'attributes'=>[],'content'=>$v['content']??'']);
            }else{
                $attrs=SiteControlPanel::validateFields($catalog[$name]['fields'],$v);
                foreach($attrs as $key=>$value)if(is_array($value))$attrs[$key]='json64:'.rtrim(strtr(base64_encode(json_encode($value,JSON_THROW_ON_ERROR)),'+/','-_'),'=');
                $out.=shortcode()->generateShortcode($name,$attrs,'');
            }
        }
        if($fixed)throw new RuntimeException('invalid_block_fields');
        return $out;
    }
}
