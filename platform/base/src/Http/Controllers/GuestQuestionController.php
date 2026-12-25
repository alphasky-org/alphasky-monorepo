<?php

namespace Alphasky\Base\Http\Controllers;

use Alphasky\Base\Supports\GuestQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class GuestQuestionController
{
    public function issue(Request $request): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store, private'];
        if (GuestQuestion::signedIn($request)) {
            return response()->json(['required' => false], 200, $headers);
        }

        if ($retry = GuestQuestion::retryAfter($request, 'issue', 30)) {
            return response()->json(['error' => true, 'retry_after' => $retry], 429, $headers + ['Retry-After' => $retry]);
        }

        return response()->json(['required' => true] + GuestQuestion::issue($request), 200, $headers);
    }

    public function image(Request $request, string $id): Response
    {
        if ($retry = GuestQuestion::retryAfter($request, 'image', 60)) {
            return response('', 429, ['Retry-After' => $retry, 'Cache-Control' => 'no-store']);
        }

        return response(GuestQuestion::image($request, $id), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function client(): Response
    {
        return $this->asset('client.js', 'application/javascript');
    }

    public function style(): Response
    {
        return $this->asset('style.css', 'text/css');
    }

    private function asset(string $file, string $type): Response
    {
        return response(file_get_contents(__DIR__.'/../../../resources/guest-message/'.$file), 200, [
            'Content-Type' => $type.'; charset=utf-8',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
