<?php
namespace Alphasky\Theme\Http\Controllers;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Http\Controllers\BaseController;
use Alphasky\Theme\Studio\DesignStudio;
use Alphasky\Theme\Studio\ReferencePalette;
use Illuminate\Http\Request;

final class DesignStudioController extends BaseController
{
    private function actor(Request $request): int
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasPermission('theme.options'),403);
        return (int)$user->getKey();
    }

    public function index(Request $request)
    {
        $this->actor($request);
        $this->pageTitle('AlphaSky Studio');
        return response()->view('packages/theme::studio.editor')->withHeaders([
            'Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer',
        ]);
    }

    public function edit(Request $request, DesignStudio $studio)
    {
        $id = $this->actor($request);
        $input = $request->validate([
            'page'=>'required|string|max:800',
            'action'=>'required|in:load,save,publish,restore,discard,share,reference',
            'token'=>'nullable|uuid','head'=>'required_unless:action,load,reference|integer|min:0',
            'document'=>'required_if:action,save|array',
            'target'=>'required_if:action,restore|integer|min:0',
            'confirmed'=>'sometimes|boolean','url'=>'required_if:action,reference|string|max:1500',
        ]);
        $path = $studio->path($input['page']);
        $data = $input['action']==='reference'
            ? app(ReferencePalette::class)->inspect($input['url'])
            : $studio->handle($path,$id,$input);
        return response()->json($data)->header('Cache-Control','private, no-store');
    }

    public function review(Request $request, DesignStudio $studio, string $id)
    {
        $page = $studio->path((string)$request->query('page'));
        try {
            $document = $studio->shared($page,$id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            if ($exception->getStatusCode() !== 410) throw $exception;
            return response('Preview expired / انتهت صلاحية المعاينة',410)->header('Cache-Control','no-store');
        }
        return response()->view('packages/theme::studio.review',compact('page','document'))->withHeaders([
            'Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer',
            'X-Robots-Tag'=>'noindex, nofollow','X-Frame-Options'=>'DENY',
        ]);
    }
}
