<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile (https://developers.cloudflare.com/turnstile/). Only actions are protected
 * (sign-up, sign-in, password reset, a guest's first upload) - never page views, so search engines
 * and AI crawlers read every public page as before.
 *
 * Disabled when TURNSTILE_SITE_KEY / TURNSTILE_SECRET_KEY are empty. Dev can use Cloudflare's test
 * keys (always pass): 1x00000000000000000000AA / 1x0000000000000000000000000000000AA.
 */
class Turnstile
{
    public static function enabled(): bool
    {
        return (bool) config('services.turnstile.site_key') && (bool) config('services.turnstile.secret_key');
    }

    public static function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    public function verify(?string $token, ?string $ip = null, ?string $action = null): bool
    {
        if (! self::enabled()) {
            return true;
        }
        if (! $token || strlen($token) > 2048) {
            return false;
        }
        try {
            $res = Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
            $ok = (bool) $res->json('success');
            if ($ok && $action && $res->json('action') && $res->json('action') !== $action) {
                return false;
            }
            if (! $ok) {
                Log::info('turnstile: rejected', ['codes' => $res->json('error-codes'), 'ip' => $ip]);
            }

            return $ok;
        } catch (Throwable $e) {
            // Cloudflare unreachable: fail open, the heuristics and rate limits still apply
            Log::warning('turnstile: verify failed: '.$e->getMessage());

            return true;
        }
    }
}
