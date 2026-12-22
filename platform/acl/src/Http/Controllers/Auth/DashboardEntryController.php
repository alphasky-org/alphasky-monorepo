<?php

namespace Alphasky\ACL\Http\Controllers\Auth;

use Alphasky\Base\Supports\WebsiteDesign\DashboardEntry;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Support\Facades\Auth;

final class DashboardEntryController
{
    public function enter(Request $request)
    {
        abort_unless($request->isSecure() && $request->getSchemeAndHttpHost() === rtrim(config('app.url'), '/')
            && config('core.base.general.copilot.user_id'), 403);

        if ($request->isMethod('get')) {
            // The secret never enters a GET, referrer, analytics script or browser history entry.
            $nonce = bin2hex(random_bytes(16));
            $html = '<!doctype html><meta charset="utf-8"><title>AlphaSky</title>'
                .'<form method="post">'.csrf_field().'<input type="hidden" name="entry"></form>'
                .'<script nonce="'.$nonce.'">const key=location.hash.slice(1);history.replaceState(null,"",location.pathname);'
                .'if(/^[a-f0-9]{64}$/.test(key)){document.forms[0].elements.entry.value=key;document.forms[0].submit()}'
                .'else location.replace('.json_encode(route('access.login', [], false)).')</script>';

            return response($html)->withHeaders([
                'Cache-Control'=>'no-store, private', 'Referrer-Policy'=>'no-referrer',
                'Content-Security-Policy'=>"default-src 'none'; script-src 'nonce-$nonce'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'",
            ]);
        }

        $ticket = $request->post('entry');
        $request->request->remove('entry');
        abort_unless(is_string($ticket), 403);
        [$owner, $target] = DashboardEntry::consume($ticket);
        $guard = Auth::guard('web');
        abort_if($guard->check() && !$guard->user()->is($owner), 403);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->merge(['username'=>$owner->username,'email'=>$owner->email]);
        $login = static function ($request, $next) use ($guard, $owner) {
            foreach (apply_filters('core_acl_login_attempt_callbacks', []) as $callback) {
                abort_if($callback($owner) === false, 403);
            }
            $guard->login($owner, false);
            return $next($request);
        };

        return app(Pipeline::class)->send($request)
            ->through(apply_filters('core_acl_login_pipeline', [$login]))
            ->then(static function () use ($guard, $owner, $target) {
                abort_unless($guard->user()?->is($owner), 403);
                return redirect()->to($target, 303)->header('Cache-Control','no-store, private');
            });
    }
}
