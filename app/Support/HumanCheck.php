<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * "This browser passed a human check recently" (Turnstile on a form or the converter gate).
 * Guests need it before uploading; accounts passed it when they signed up or signed in.
 * Plus request heuristics used on upload endpoints only (never on page views).
 */
class HumanCheck
{
    public const SESSION_KEY = 'wi_human_until';

    public const TTL_MINUTES = 180;

    /** user agents of scripts and libraries; real browsers and search crawlers never upload files */
    protected const SCRIPT_UA = '/(curl|wget|python-requests|python-urllib|aiohttp|httpx|go-http-client|java\/|okhttp|libwww-perl|php\/|guzzlehttp|node-fetch|axios|postmanruntime|insomnia|scrapy|headlesschrome|phantomjs)/i';

    public static function markHuman(): void
    {
        session([self::SESSION_KEY => now()->addMinutes(self::TTL_MINUTES)->timestamp]);
    }

    /** A guest must pass Turnstile before uploading (only when Turnstile is configured). */
    public static function required(): bool
    {
        return \App\Services\Security\Turnstile::enabled() && ! self::isHuman();
    }

    public static function isHuman(): bool
    {
        // signed in (passed Turnstile at sign-in/up), or a verified Tayon key: a Tayon customer
        if (auth()->check() || TayonSession::connected()) {
            return true;
        }

        return (int) session(self::SESSION_KEY, 0) > time();
    }

    /** Requests that look scripted (no UA, library UAs, no browser headers). */
    public static function looksScripted(Request $request): bool
    {
        $ua = (string) $request->userAgent();
        if ($ua === '' || strlen($ua) < 20 || preg_match(self::SCRIPT_UA, $ua)) {
            return true;
        }

        return ! $request->headers->has('accept-language');
    }

    public static function logBlocked(string $action, string $reason): void
    {
        Log::channel('single')->info('bot-check: blocked', ['action' => $action, 'reason' => $reason, 'ip' => request()->ip(), 'ua' => mb_substr((string) request()->userAgent(), 0, 160)]);
    }
}
