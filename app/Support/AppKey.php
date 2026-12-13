<?php

namespace App\Support;

/**
 * Accepts APP_KEY in Laravel's own format (base64:...) and also as a bare
 * base64 string of 32 random bytes, which is what Render's generated values
 * are. A bare value is given the prefix, so nobody has to copy a key by hand.
 */
final class AppKey
{
    /**
     * env() may return null, a boolean or a string; anything but a bare key
     * comes back unchanged for the preflight check to judge.
     */
    public static function normalise(mixed $key): mixed
    {
        if (! is_string($key) || $key === '' || str_starts_with($key, 'base64:')) {
            return $key;
        }

        $bytes = base64_decode($key, true);

        return $bytes !== false && strlen($bytes) === 32 ? 'base64:'.$key : $key;
    }
}
