<?php

namespace Alphasky\Base\Supports;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

final class GuestQuestion
{
    public const TTL = 600;

    public static function signedIn(Request $request): bool
    {
        foreach (['web', 'member', 'customer'] as $guard) {
            if ($request->hasSession() && config("auth.guards.$guard") && Auth::guard($guard)->check()) {
                return true;
            }
        }

        return $request->is('api/*') && $request->bearerToken() && config('auth.guards.sanctum')
            && Auth::guard('sanctum')->check();
    }

    // Keep budgets independent of cookies and challenge rotation.
    public static function retryAfter(Request $request, string $bucket, int $limit): int
    {
        $key = 'guest-question:'.$bucket.':'.sha1(base_path().'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return max(1, RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, 60);

        return 0;
    }

    private static function key(Request $request, string $id): string
    {
        $scope = $request->is('api/*') ? 'api:'.$request->ip() : 'web:'.$request->session()->getId();

        return 'guest-question:'.hash('sha256', base_path().'|'.$request->getHost().'|'.$scope.'|'.$id);
    }

    public static function issue(Request $request): array
    {
        $a = random_int(11, 28);
        $b = random_int(2, 9);
        $c = random_int(2, 5);
        $plus = random_int(0, 1);
        $id = bin2hex(random_bytes(24));
        $answer = ($plus ? $a + $b : $a - $b) * $c;
        abort_unless(Cache::put(self::key($request, $id), $answer, self::TTL), 503);

        return [
            'id' => $id,
            'question' => "($a ".($plus ? '+' : '−')." $b) × $c",
            'expires_in' => self::TTL,
        ];
    }

    public static function consume(Request $request): bool
    {
        $id = $request->input('guest_challenge');
        if (! is_string($id) || ! preg_match('/\A[a-f0-9]{48}\z/', $id)) {
            return false;
        }
        $key = self::key($request, $id);
        // File and database caches need a lock around the read-and-delete.
        return (bool) Cache::lock($key.':consume', 10)->get(function () use ($request, $key) {
            $expected = Cache::get($key);
            if ($expected === null || ! Cache::forget($key)) {
                return false;
            }

            $value = $request->input('guest_answer');
            if (! is_int($value) && ! is_string($value)) {
                return false;
            }
            $digits = strtr(trim((string) $value), array_combine(
                preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
                str_split('01234567890123456789')
            ));

            return preg_match('/\A[0-9]{1,3}\z/', $digits) && (int) $digits === (int) $expected;
        });
    }
}
