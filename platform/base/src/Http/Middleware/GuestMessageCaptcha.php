<?php

namespace Alphasky\Base\Http\Middleware;

use Alphasky\Base\Supports\GuestQuestion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class GuestMessageCaptcha
{
    // Match the registered route, never an optional form field supplied by a caller.
    public static function protects(Request $request): bool
    {
        $route = $request->route();
        if (! $route || ! $request->isMethod('POST')) {
            return false;
        }
        if (in_array('guest.message', $route->middleware(), true)
            || str_ends_with((string) $route->getName(), 'public.send.contact')) {
            return true;
        }

        return (bool) preg_match(
            '~(?:^|/)(?:contact/send|api/v1/contacts|visitor-message/send|share-inquiry/send|fob-comment/comments(?:/[^/]+/reply)?)$~D',
            $route->uri()
        );
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::protects($request) && ! $request->attributes->get(self::class)) {
            if (! GuestQuestion::signedIn($request)) {
                $retry = GuestQuestion::retryAfter($request, 'submit', 12);
                if ($retry || ! GuestQuestion::consume($request)) {
                    return $this->reject($request, $retry);
                }
            }
            $request->attributes->set(self::class, true);
            foreach (['guest_answer', 'guest_challenge'] as $field) {
                $request->request->remove($field);
                $request->query->remove($field);
                if ($request->isJson()) {
                    $request->json()->remove($field);
                }
            }
        }

        $response = $next($request);
        if ($request->isMethod('GET') && $response->isOk()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->is(config('core.base.general.admin_dir', 'admin').'/*', 'admin', 'admin/*')) {
            $this->attachClient($response);
        }

        return $response;
    }

    private function reject(Request $request, int $retry): Response
    {
        $ar = str_starts_with(app()->getLocale(), 'ar') || $request->header('X-Guest-Language') === 'ar';
        $message = $retry
            ? ($ar ? 'محاولات كثيرة. انتظر دقيقة ثم حاول مجددًا.' : 'Too many attempts. Wait a minute and try again.')
            : ($ar ? 'الإجابة غير صحيحة أو انتهت صلاحية السؤال. أجب عن السؤال الجديد.' : 'Incorrect or expired answer. Please solve the new question.');
        $status = $retry ? 429 : 422;
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($retry) {
            $headers['Retry-After'] = $retry;
        }
        if ($request->expectsJson() || $request->is('api/*') || ! $request->hasSession()) {
            return response()->json([
                'error' => true, 'ok' => false, 'message' => $message,
                'errors' => ['guest_answer' => [$message]], 'invalid' => ['guest_answer'],
            ], $status, $headers);
        }
        if ($retry) {
            return response($message, $status, $headers);
        }

        return back()->withInput($request->except(['guest_answer', 'guest_challenge', '_token', 'password', 'password_confirmation']))
            ->withErrors(['guest_answer' => $message]);
    }

    // Discover existing installed forms as well as newly marked forms. No per-user
    // state is ever embedded in a cacheable page or shared between visitors.
    private function attachClient(Response $response): void
    {
        $html = $response->getContent();
        if (! $html || str_contains($html, 'data-guest-client') || ($pos = strripos($html, '</body>')) === false) {
            return;
        }
        $custom = [];
        if (stripos($html, '<form') !== false && str_contains($html, '/api/')) {
            foreach (app('router')->getRoutes() as $route) {
                if (in_array('POST', $route->methods(), true) && in_array('guest.message', $route->middleware(), true)
                    && str_starts_with($route->uri(), 'api/') && str_contains($html, $route->uri())) {
                    $custom[] = '/'.$route->uri();
                }
            }
        }
        if (! $custom && ! preg_match('~contact/send|api/v1/contacts|visitor-message/send|share-inquiry/send|fob-comment|data-guest-message|class="contact-form~i', $html)) {
            return;
        }
        $paths = e(json_encode($custom, JSON_THROW_ON_ERROR));
        $base = e(url('/guest-message'));
        $assets = '<link rel="stylesheet" href="'.$base.'/style?v=3">'
            .'<script data-guest-client data-guest-paths="'.$paths.'" defer src="'.$base.'/client?v=2"></script>';
        $response->setContent(substr_replace($html, $assets, $pos, 0));
        $response->headers->remove('Content-Length');
    }
}
