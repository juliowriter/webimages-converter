<?php

namespace App\Support;

/**
 * Which Tayon Integration Key this browser uses: a key kept in the session (guests, or accounts
 * that chose not to save it), or one of the account's saved, encrypted connections.
 */
class TayonSession
{
    public const KEY = 'tayon_token';

    public const CONNECTION = 'tayon_connection_id';

    public const OFF = 'tayon_off';

    public static function token(): ?string
    {
        if ($t = session(self::KEY)) {
            return $t;
        }
        if (! auth()->check() || session(self::OFF)) {
            return null;
        }
        $q = auth()->user()->tayonConnections();
        $c = ($id = session(self::CONNECTION)) ? (clone $q)->find($id) : null;
        $c ??= $q->latest('last_used_at')->first();

        return $c?->token;
    }

    /** session key: sha1 of the last token Tayon accepted, and when */
    public const VERIFIED = 'tayon_verified';

    public const VERIFY_EVERY = 600;

    /**
     * A usable Tayon key is active. It lifts the hourly limit and the human check, so the key is
     * re-checked with Tayon at most every 10 minutes: a revoked key is dropped. When Tayon cannot
     * be reached the key keeps counting (a network problem is not the user's fault).
     */
    public static function connected(): bool
    {
        $token = self::token();
        if ($token === null) {
            return false;
        }
        $seen = session(self::VERIFIED);
        if (is_array($seen) && ($seen['h'] ?? null) === sha1($token) && ($seen['at'] ?? 0) > time() - self::VERIFY_EVERY) {
            return true;
        }
        try {
            app(\App\Services\Tayon\TayonMedia::class)->me($token);
        } catch (\App\Services\Tayon\TayonException $e) {
            if ($e->isAuth()) {
                self::rejected();

                return false;
            }

            return true;
        }
        self::verified($token);

        return true;
    }

    /** Tayon just accepted this key (a me() call succeeded). */
    public static function verified(string $token): void
    {
        session([self::VERIFIED => ['h' => sha1($token), 'at' => time()]]);
    }

    /** Tayon refused the active key: stop using it in this session. */
    public static function rejected(): void
    {
        self::forget();
        session()->forget(self::VERIFIED);
    }

    public static function useKey(string $token): void
    {
        session([self::KEY => $token]);
        session()->forget([self::CONNECTION, self::OFF]);
    }

    public static function useConnection(int $id): void
    {
        session()->forget([self::KEY, self::OFF]);
        session([self::CONNECTION => $id]);
    }

    public static function forget(): void
    {
        session()->forget([self::KEY, self::CONNECTION]);
        session([self::OFF => true]);
    }
}
