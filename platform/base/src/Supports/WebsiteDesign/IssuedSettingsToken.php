<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;

/** One-time authenticated delivery. Neither the AI plan nor its receipt ever sees the plaintext token. */
final class IssuedSettingsToken
{
    private static function key(string $claim, User $actor): string
    {
        if (! Str::isUuid($claim)) {
            throw new RuntimeException('invalid_settings_operation');
        }

        return 'settings-token-claim:'.$actor->getAuthIdentifier().':'.$claim;
    }

    public static function store(string $claim, User $actor, string $token): void
    {
        if (! Cache::put(self::key($claim, $actor), Crypt::encryptString($token), now()->addMinutes(10))) {
            throw new RuntimeException('settings_token_handoff_unavailable');
        }
    }

    public static function reveal(string $claim, User $actor): string
    {
        if (! $actor->hasPermission('api.sanctum-token.create')) {
            throw new AuthorizationException;
        }
        $key = self::key($claim, $actor);

        return Cache::lock($key.':lock', 10)->block(3, function () use ($key) {
            $sealed = Cache::pull($key);
            if (! is_string($sealed)) {
                throw new RuntimeException('settings_token_unavailable');
            }

            return Crypt::decryptString($sealed);
        });
    }
}
