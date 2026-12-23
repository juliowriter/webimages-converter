<?php

namespace App\Services\Tayon;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** HTTP client for the /api/v1/media endpoints on app.tayon.ai (Bearer Integration Key). */
class TayonMediaClient implements TayonMedia
{
    public function __construct(protected string $baseUrl) {}

    public function me(string $token): array
    {
        $d = $this->call($token, 'get', '/api/v1/media/me');

        return [
            'account' => ['name' => (string) ($d['account']['name'] ?? '')],
            'can_read' => (bool) ($d['can_read'] ?? false),
            'can_upload' => (bool) ($d['can_upload'] ?? false),
            'max_upload_bytes' => (int) ($d['max_upload_bytes'] ?? 8 * 1024 * 1024),
            'allowed_ext' => array_values(array_map('strval', (array) ($d['allowed_ext'] ?? []))),
        ];
    }

    public function folders(string $token): array
    {
        return collect($this->call($token, 'get', '/api/v1/media/folders')['folders'] ?? [])
            ->map(fn ($f) => ['uid' => (string) $f['uid'], 'title' => (string) $f['title'], 'count' => (int) ($f['count'] ?? 0)])
            ->values()->all();
    }

    public function createFolder(string $token, string $title): array
    {
        $f = $this->call($token, 'post', '/api/v1/media/folders', ['title' => $title])['folder'] ?? [];

        return ['uid' => (string) ($f['uid'] ?? ''), 'title' => (string) ($f['title'] ?? $title), 'count' => (int) ($f['count'] ?? 0)];
    }

    public function media(string $token, ?string $folderUid, string $search, int $page, int $perPage = 24): array
    {
        $d = $this->call($token, 'get', '/api/v1/media', array_filter([
            'folder' => $folderUid,
            'search' => $search !== '' ? $search : null,
            'ext' => 'jpg,jpeg,png,webp',
            'page' => max(1, $page),
            'per_page' => $perPage,
        ]));

        return [
            'items' => array_values($d['items'] ?? []),
            'meta' => [
                'page' => (int) ($d['meta']['page'] ?? $page),
                'per_page' => (int) ($d['meta']['per_page'] ?? $perPage),
                'total' => (int) ($d['meta']['total'] ?? 0),
                'last_page' => (int) ($d['meta']['last_page'] ?? 1),
            ],
        ];
    }

    public function download(string $token, string $uid, string $dest, int $maxBytes): array
    {
        try {
            $res = $this->http($token)->timeout(60)->withOptions(['sink' => $dest])
                ->get('/api/v1/media/'.rawurlencode($uid).'/file');
        } catch (ConnectionException) {
            throw new TayonException(__('Could not reach Tayon. Please try again.'), 'network');
        }
        if (! $res->successful()) {
            @unlink($dest);
            $this->unwrap($res);
        }
        if (! is_file($dest) || filesize($dest) > $maxBytes) {
            @unlink($dest);
            throw new TayonException(__('This Tayon image is too large to import.'), 'too_large');
        }

        return [
            'uid' => $uid,
            'filename' => $this->filename($res) ?? $uid,
            'mime' => (string) $res->header('Content-Type'),
            'bytes' => filesize($dest),
        ];
    }

    public function upload(string $token, string $path, string $filename, ?string $folderUid, ?string $folderTitle, ?string $title = null): array
    {
        try {
            $res = $this->http($token)->timeout(120)
                ->attach('file', fopen($path, 'r'), $filename, ['Content-Type' => 'image/webp'])
                ->post('/api/v1/media', array_filter([
                    'folder_uid' => $folderUid,
                    'folder_title' => $folderUid ? null : self::clip($folderTitle),
                    'title' => self::clip($title),
                ]));
        } catch (ConnectionException) {
            throw new TayonException(__('Could not reach Tayon. Please try again.'), 'network');
        }

        return $this->unwrap($res)['item'] ?? [];
    }

    /** Tayon caps titles (image and folder) at 100 characters. */
    public const TITLE_MAX = 100;

    public static function clip(?string $s): ?string
    {
        $s = $s === null ? null : trim($s);

        return $s === null || $s === '' ? null : mb_substr($s, 0, self::TITLE_MAX);
    }

    protected function http(string $token): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)->withToken($token)->acceptJson()->timeout(30);
    }

    protected function call(string $token, string $method, string $path, array $data = []): array
    {
        try {
            $req = $this->http($token)->retry(2, 1000, fn ($e) => $e instanceof ConnectionException, throw: false);
            $res = $method === 'post' ? $req->post($path, $data) : $req->get($path, $data);
        } catch (ConnectionException) {
            throw new TayonException(__('Could not reach Tayon. Please try again.'), 'network');
        }

        return $this->unwrap($res);
    }

    protected function unwrap(Response $res): array
    {
        $json = $res->json();
        $code = is_array($json) ? ($json['code'] ?? null) : null;
        if ($res->status() === 401) {
            throw new TayonException(__('Tayon rejected this key. Check that it is an active Integration Key with API access.'), 'auth');
        }
        if ($res->status() === 403) {
            if ($code === 'PERMISSION_DENIED') {
                throw new TayonException(__('This Tayon key\'s team member does not have access to this part of the Media library.'), 'permission');
            }
            throw new TayonException(__('Tayon rejected this key. Check that it is an active Integration Key with API access.'), 'auth');
        }
        if ($res->status() === 429) {
            throw new TayonException(__('Tayon rate limit reached. Please wait a moment.'), 'rate_limit', (int) ($res->header('Retry-After') ?: 10));
        }
        if ($res->status() === 404 && ! $code) {
            throw new TayonException(__('The Tayon media library API is not available yet.'), 'unavailable');
        }
        if ($res->status() === 413) {
            throw new TayonException(__('This file is larger than Tayon accepts.'), 'too_large');
        }
        if (! $res->successful() || ! is_array($json) || ($json['success'] ?? false) !== true) {
            throw new TayonException((is_array($json) ? ($json['error'] ?? null) : null) ?: __('Tayon returned an unexpected error.'), 'error');
        }

        return $json['data'] ?? [];
    }

    protected function filename(Response $res): ?string
    {
        $cd = (string) $res->header('Content-Disposition');
        if (preg_match("/filename\\*=UTF-8''([^;]+)/i", $cd, $m)) {
            return rawurldecode($m[1]);
        }
        if (preg_match('/filename="?([^";]+)"?/i', $cd, $m)) {
            return $m[1];
        }

        return null;
    }
}
