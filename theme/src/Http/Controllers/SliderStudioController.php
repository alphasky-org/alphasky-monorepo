<?php

namespace Alphasky\Theme\Http\Controllers;

use Alphasky\Base\Http\Controllers\BaseController;
use Alphasky\Base\Supports\WebsiteDesign\SliderStudio;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

final class SliderStudioController extends BaseController
{
    public function index(Request $request, SliderStudio $studio)
    {
        $template = $request->routeIs('theme.studio.classic.index') ? 'classic' : 'wowy-hero';
        $this->pageTitle(trans('packages/theme::studio.title'));
        try {
            $data = $studio->preview($request->user(), $template);
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $data = ['unavailable'=>true];
        }
        return response()->view('packages/theme::slider-studio', $data)
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function publish(Request $request, SliderStudio $studio)
    {
        $input = $request->validate(['ticket'=>'required|string|max:4096', 'template'=>'required|in:classic,wowy-hero']);
        try {
            $status = $studio->publish($request->user(), $input['ticket']);
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            $status = 'retry';
        }
        $next = $input['template'];
        if (in_array($status, ['published','restored'], true)) {
            $next = $next === 'classic' ? 'wowy-hero' : 'classic';
        }
        return redirect()->route('theme.studio.'.$next.'.index')->with('studio_status', $status);
    }
}
