<?php

namespace Alphasky\Theme\Studio;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;

/** One atomic head per page and theme. Public output only reads published revisions. */
final class DesignStudio
{
    public const EMPTY = ['version'=>1, 'elements'=>[], 'order'=>[]];

    public function path(string $path): string
    {
        $path = rawurldecode($path);
        abort_unless(mb_strlen($path) <= 400 && preg_match('~^/(?:[\pL\pM\pN_-]+/)*[\pL\pM\pN_-]*$~uD', $path), 422);
        $path = rtrim($path,'/') ?: '/';
        abort_if(Str::startsWith($path.'/', ['/'.trim(\Alphasky\Base\Facades\BaseHelper::getAdminPrefix(),'/').'/', '/api/', '/studio-review/']), 422);
        return $path;
    }

    private function file(string $path): string
    {
        return storage_path('app/private/design-studio/'.hash('sha256', config('app.url').'|'.\Alphasky\Theme\Facades\Theme::getThemeName().'|'.$path).'.json');
    }

    private function read(string $file): array
    {
        if (!is_file($file)) {
            return ['head'=>0, 'history'=>[[
                'revision'=>0, 'time'=>null, 'document'=>self::EMPTY, 'action'=>'original',
            ]], 'drafts'=>[], 'shares'=>[]];
        }
        return json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
    }

    public function live(string $path): ?array
    {
        $file = $this->file(rtrim(rawurldecode($path), '/') ?: '/');
        if (!is_file($file)) return null;
        $state = $this->read($file);
        return $state['head'] ? $state['history'][$state['head']] : null;
    }

    public static function validate(array $doc): array
    {
        abort_unless(($doc['version'] ?? null) === 1 && is_array($doc['elements'] ?? null)
            && is_array($doc['order'] ?? null) && array_is_list($doc['order']) && count($doc) === 3
            && count($doc['elements']) <= 400 && count($doc['order']) <= 120
            && strlen(json_encode($doc, JSON_THROW_ON_ERROR)) <= 131072, 422);
        $key = static fn($id) => is_string($id) && preg_match('/^[a-z][a-z0-9]{0,14}-[0-9a-f]{8}-[0-9]{1,5}$/D', $id);
        foreach ($doc['elements'] as $id=>$styles) {
            abort_unless($key($id) && is_array($styles) && $styles, 422);
            foreach ($styles as $name=>$value) {
                $ok = match ($name) {
                    'text' => is_string($value) && mb_strlen($value) <= 2000 && trim($value) !== '',
                    'color', 'backgroundColor' => is_string($value) && preg_match('/^#[a-fA-F0-9]{6}$/D',$value),
                    'fontSize' => is_int($value) && $value >= 10 && $value <= 96,
                    'paddingBlock', 'borderRadius' => is_int($value) && $value >= 0 && $value <= 120,
                    'columns' => is_int($value) && $value >= 1 && $value <= 4,
                    'flatSurface' => $value===true,
                    'textAlign' => in_array($value, ['left','center','right','start','end'],true),
                    'fontWeight' => in_array($value,[400,500,600,700,800],true),
                    default => false,
                };
                abort_unless($ok,422);
            }
        }
        foreach ($doc['order'] as $id) abort_unless($key($id),422);
        abort_unless(count(array_unique($doc['order'])) === count($doc['order']),422);
        return $doc;
    }

    public function shared(string $path, string $id): array
    {
        $state = $this->read($this->file($path));
        $share = $state['shares'][$id] ?? null;
        abort_unless($share && $share['expires'] > time(),410);
        return $share['document'];
    }

    public function handle(string $path, int $actor, array $input): array
    {
        $file = $this->file($path);
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) abort(503);
        $lock = fopen($file.'.lock','c');
        if (!$lock || !flock($lock,LOCK_EX)) abort(503);
        try {
            $state = $this->read($file);
            $head = $state['head'];
            $draft = $state['drafts'][$actor] ?? null;
            $action = $input['action'];
            $result = [];
            if ($action !== 'load') {
                abort_unless(($input['head'] ?? null) === $head && ($input['token'] ?? null) === ($draft['token'] ?? null),409);
                $state['shares'] = array_filter($state['shares'], fn($s)=>$s['expires']>time());
                if ($action === 'save') {
                    abort_if($draft && $draft['base'] !== $head,409);
                    $doc = self::validate($input['document'] ?? []);
                    $state['drafts'][$actor] = ['document'=>$doc,'base'=>$head,'token'=>Str::uuid()->toString()];
                } elseif ($action === 'discard') {
                    unset($state['drafts'][$actor]);
                } elseif ($action === 'share') {
                    abort_unless($draft && $draft['base'] === $head,409);
                    $id = Str::uuid()->toString();
                    $expires = now()->addMinutes(30);
                    $state['shares'] = array_filter($state['shares'], fn($s)=>$s['actor']!==$actor);
                    $state['shares'][$id] = ['expires'=>$expires->timestamp,'actor'=>$actor,'document'=>$draft['document']];
                    $result['url'] = URL::temporarySignedRoute('studio.review',$expires,['id'=>$id,'page'=>$path]);
                } elseif (in_array($action,['publish','restore'],true)) {
                    abort_unless(($input['confirmed'] ?? null) === true,422);
                    if ($action === 'publish') {
                        abort_unless($draft && $draft['base']===$head,409);
                        $doc = $draft['document'];
                    } else {
                        $target = $input['target'] ?? null;
                        abort_unless(!$draft && is_int($target) && $target >= 0 && $target < $head,409);
                        $doc = $state['history'][$target]['document'];
                    }
                    if ($state['history'][$head]['document'] !== $doc) {
                        $state['head']++;
                        $state['history'][] = ['revision'=>$state['head'],'time'=>gmdate('c'),'actor'=>$actor,
                            'document'=>$doc,'action'=>$action,'restored_from'=>$target ?? null];
                    }
                    unset($state['drafts'][$actor]);
                } else {
                    abort(422);
                }
                if (in_array($action,['discard','restore','publish'],true)) {
                    $state['shares'] = array_filter($state['shares'], fn($s)=>$s['actor']!==$actor);
                }
                $tmp = tempnam($dir, 'studio-');
                try {
                    $json = json_encode($state, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
                    if (file_put_contents($tmp,$json)!==strlen($json) || !rename($tmp,$file)) abort(503);
                } finally {
                    if (is_file($tmp)) unlink($tmp);
                }
            }
            return $result + ['head'=>$state['head'],'history'=>$state['history'],'draft'=>$state['drafts'][$actor] ?? null];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
