<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Transactional email through the Rexset API (REXSET_EMAIL_API_KEY).
 * Messages go out from MAIL_FROM_ADDRESS, which must be a mailbox on Rexset.
 */
class RexsetMailer
{
    public function send(string $to, string $subject, string $html): bool
    {
        $cfg = config('services.rexset');
        if (empty($cfg['key'])) {
            Log::warning('Rexset key missing; email not sent', ['to' => $to, 'subject' => $subject]);

            return false;
        }
        try {
            $res = Http::timeout(15)
                ->withHeaders(['X-API-Key' => $cfg['key']])
                ->post(self::endpoint((string) $cfg['url']), [
                    'from' => $cfg['from'],
                    'from_name' => $cfg['from_name'],
                    'to' => $to,
                    'subject' => $subject,
                    'body' => $html,
                    'is_html' => true,
                ]);
            if (! $res->successful()) {
                Log::warning('Rexset send failed', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
            }

            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('Rexset send error: '.$e->getMessage());

            return false;
        }
    }

    /** Accepts the API base (https://send.rexset.com) or the full send.php URL. */
    public static function endpoint(string $url): string
    {
        $url = rtrim($url, '/');

        return str_ends_with($url, '.php') ? $url : $url.'/send.php';
    }
}
