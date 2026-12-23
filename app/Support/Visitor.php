<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The current visitor: a signed-in user, or an anonymous browser identified by
 * the long-lived `wi_guest` cookie (set by the EnsureGuestToken middleware).
 */
class Visitor
{
    public const COOKIE = 'wi_guest';

    protected static ?string $guestToken = null;

    public static function userId(): ?int
    {
        return auth()->id();
    }

    public static function guestToken(): ?string
    {
        if (static::$guestToken) {
            return static::$guestToken;
        }
        $cookie = request()->cookie(static::COOKIE);

        return is_string($cookie) && Str::isUuid($cookie) ? $cookie : null;
    }

    public static function setGuestToken(string $token): void
    {
        static::$guestToken = $token;
    }

    public static function reset(): void
    {
        static::$guestToken = null;
    }
}
