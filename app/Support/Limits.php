<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-visitor limits.
 *  - batch: guests 10 files × 15 MB, accounts 50 files × 25 MB (config/webimage.php)
 *  - hourly: guests 20 images, accounts 50 images, no hourly limit with a connected Tayon account
 */
class Limits
{
    public static function isUser(): bool
    {
        return auth()->check();
    }

    public static function tier(): string
    {
        return self::isUser() ? 'user' : 'guest';
    }

    public static function maxFiles(): int
    {
        return (int) config('webimage.limits.'.self::tier().'.max_files');
    }

    public static function maxMb(): int
    {
        return (int) config('webimage.limits.'.self::tier().'.max_mb');
    }

    public static function maxBytes(): int
    {
        return self::maxMb() * 1024 * 1024;
    }

    public static function retentionMinutes(bool $user): int
    {
        return (int) config('webimage.limits.'.($user ? 'user' : 'guest').'.retention_minutes');
    }

    /** A Tayon account is connected: a saved connection (accounts) or a verified token in this session. */
    public static function tayonConnected(): bool
    {
        return TayonSession::connected();
    }

    /** Images per hour, or null for unlimited. */
    public static function perHour(): ?int
    {
        if (self::tayonConnected()) {
            return config('webimage.limits.tayon_per_hour');
        }

        return (int) config('webimage.limits.'.self::tier().'.per_hour');
    }

    /** Rate-limit keys: the account, or the guest cookie and the IP (cookies are easy to clear). */
    protected static function keys(): array
    {
        if ($id = auth()->id()) {
            return ['img:u:'.$id];
        }

        return ['img:g:'.(Visitor::guestToken() ?? '-'), 'img:ip:'.request()->ip()];
    }

    public static function remaining(): ?int
    {
        $max = self::perHour();
        if ($max === null) {
            return null;
        }
        $used = max(array_map(fn ($k) => RateLimiter::attempts($k), self::keys()));

        return max(0, $max - $used);
    }

    /** Count n converted images against the hourly allowance. */
    public static function hit(int $n): void
    {
        if ($n < 1 || self::perHour() === null) {
            return;
        }
        foreach (self::keys() as $k) {
            RateLimiter::increment($k, 3600, $n);
        }
    }

    /** Minutes until the hourly allowance resets (rounded up). */
    public static function resetsInMinutes(): int
    {
        $s = max(array_map(fn ($k) => RateLimiter::availableIn($k), self::keys()));

        return (int) max(1, ceil($s / 60));
    }
}
