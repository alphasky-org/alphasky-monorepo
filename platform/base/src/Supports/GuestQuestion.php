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
        $id = bin2hex(random_bytes(24));
        $answer = sprintf('%04d', random_int(0, 9999));
        abort_unless(Cache::put(self::key($request, $id), $answer, self::TTL), 503);
        $prefix = $request->is('api/*') ? 'api/v1/' : '';

        return [
            'id' => $id,
            'image_url' => url($prefix.'guest-message/image/'.$id),
            'digits' => 4,
            'expires_in' => self::TTL,
        ];
    }

    public static function image(Request $request, string $id): string
    {
        $code = Cache::get(self::key($request, $id));
        abort_unless(is_string($code) && preg_match('/\A[0-9]{4}\z/', $code), 404);
        $canvas = imagecreatetruecolor(252, 92);
        $paper = imagecolorallocate($canvas, 239, 245, 255);
        $ink = imagecolorallocate($canvas, 19, 49, 99);
        $accent = imagecolorallocate($canvas, 39, 69, 141);
        $dot = imagecolorallocate($canvas, 186, 207, 240);
        imagefill($canvas, 0, 0, $paper);
        $wave = imagecolorallocate($canvas, 205, 222, 248);
        $phase = random_int(0, 62) / 10;
        for ($x = 0; $x < 252; $x++) {
            $y = (int) round(46 + 17 * sin($phase + $x / 36));
            imageline($canvas, $x, $y, $x, $y + 2, $wave);
        }
        for ($i = 0; $i < 66; $i++) {
            imagefilledellipse($canvas, random_int(0, 251), random_int(0, 91), 3, 3, $dot);
        }
        $font = __DIR__.'/../../public/fonts/Roboto-Bold.ttf';
        foreach (str_split($code) as $i => $digit) {
            imagettftext($canvas, 42, random_int(-4, 4), 29 + 54 * $i, 66 + random_int(-2, 2),
                $i % 2 ? $accent : $ink, $font, $digit);
        }
        ob_start();
        try {
            imagepng($canvas);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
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
            if (! is_string($value) && ! is_int($value)) {
                return false;
            }
            $digits = strtr(trim((string) $value), array_combine(
                preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
                str_split('01234567890123456789')
            ));

            return is_string($expected) && preg_match('/\A[0-9]{4}\z/', $digits) && hash_equals($expected, $digits);
        });
    }
}
