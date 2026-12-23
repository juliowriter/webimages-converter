<?php

namespace App\Services\Tayon;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * POST {TAYON_APP_URL}/api/v1/free-tools/exchange with this tool's secret. One call per code: the
 * code is consumed even by a failed exchange, so there is no retry. Never logs the code, key or secret.
 */
class TayonLaunchClient implements TayonLaunch
{
    public function __construct(protected string $appUrl, protected ?string $secret) {}

    public function exchange(string $code): array
    {
        if (! $this->secret) {
            throw new TayonLaunchException('TAYON_LAUNCH_SECRET is not set', 'unauthorized');
        }
        try {
            $res = Http::timeout(10)->connectTimeout(5)->acceptJson()
                ->withToken($this->secret)
                ->post($this->appUrl.'/api/v1/free-tools/exchange', ['code' => $code]);
        } catch (Throwable $e) {
            throw new TayonLaunchException('Tayon unreachable: '.class_basename($e), 'unavailable');
        }

        $kind = match ($res->status()) {
            200 => null,
            401, 403 => 'unauthorized',
            404 => 'expired',
            429 => 'rate_limit',
            default => 'unavailable',
        };
        if ($kind) {
            throw new TayonLaunchException('Tayon exchange failed with HTTP '.$res->status(), $kind);
        }

        $data = $res->json('data');
        if ($res->json('success') !== true || ! is_array($data)
            || ! is_string($data['tayon_account_uid'] ?? null) || $data['tayon_account_uid'] === ''
            || ! filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL)) {
            throw new TayonLaunchException('Tayon exchange returned an unexpected body', 'unavailable');
        }

        return [
            'tayon_account_uid' => mb_substr($data['tayon_account_uid'], 0, 40),
            'email' => mb_strtolower(trim($data['email'])),
            'first_name' => trim((string) ($data['first_name'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? '')),
            'locale' => in_array($data['locale'] ?? null, ['en', 'pt_BR', 'es'], true) ? $data['locale'] : null,
            'integration_key' => is_string($data['integration_key'] ?? null) && $data['integration_key'] !== '' ? $data['integration_key'] : null,
        ];
    }
}
