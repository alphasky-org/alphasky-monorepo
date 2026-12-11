<?php

namespace Alphasky\Api\Http\Controllers;

use Alphasky\Base\Supports\WebsiteDesign\IssuedSettingsToken;
use Illuminate\Http\Request;
use RuntimeException;

final class IssuedTokenController
{
    public function __invoke(Request $request, string $claim)
    {
        $token = null;
        if ($request->isMethod('post')) {
            try {
                $token = IssuedSettingsToken::reveal($claim, $request->user());
            } catch (RuntimeException $error) {
                if ($error->getMessage() !== 'settings_token_unavailable') {
                    throw $error;
                }
                abort(410);
            }
        }

        return response()->view('packages/api::issued-token', compact('token', 'claim'))
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }
}
