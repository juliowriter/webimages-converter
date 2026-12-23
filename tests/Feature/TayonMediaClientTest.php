<?php

namespace Tests\Feature;

use App\Services\Tayon\TayonException;
use App\Services\Tayon\TayonMediaClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The real client against the response shapes of the Tayon media API. */
class TayonMediaClientTest extends TestCase
{
    protected function client(): TayonMediaClient
    {
        return new TayonMediaClient('https://app.example.test');
    }

    public function test_me_folders_and_media(): void
    {
        Http::fake([
            '*/api/v1/media/me' => Http::response(['success' => true, 'data' => ['account' => ['name' => 'Acme'], 'can_read' => true, 'can_upload' => true, 'max_upload_bytes' => 8388608, 'allowed_ext' => ['jpg', 'webp']]]),
            '*/api/v1/media/folders' => Http::response(['success' => true, 'data' => ['folders' => [['uid' => 'f1', 'title' => 'Uploads', 'count' => 3]]]]),
            '*/api/v1/media?*' => Http::response(['success' => true, 'data' => ['items' => [['uid' => 'i1', 'title' => 'a']], 'meta' => ['page' => 1, 'per_page' => 24, 'total' => 1, 'last_page' => 1]]]),
        ]);
        $c = $this->client();
        $this->assertSame('Acme', $c->me('k')['account']['name']);
        $this->assertSame('Uploads', $c->folders('k')[0]['title']);
        $this->assertSame('i1', $c->media('k', 'f1', 'cat', 2)['items'][0]['uid']);

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer k')
            && str_contains($r->url(), '/api/v1/media?') && $r['folder'] === 'f1' && $r['search'] === 'cat' && (int) $r['page'] === 2 && $r['ext'] === 'jpg,jpeg,png,webp');
    }

    public function test_error_mapping(): void
    {
        foreach ([
            [401, [], 'auth'],
            [403, ['success' => false, 'error' => 'x', 'code' => 'PERMISSION_DENIED'], 'permission'],
            [403, ['success' => false, 'error' => 'x', 'code' => 'FORBIDDEN'], 'auth'],
            [429, [], 'rate_limit'],
            [404, [], 'unavailable'],
            [413, ['success' => false, 'error' => 'too big', 'code' => 'BAD_REQUEST'], 'too_large'],
            [500, ['success' => false, 'error' => 'boom', 'code' => 'SERVER_ERROR'], 'error'],
        ] as [$status, $body, $kind]) {
            Http::fake(['*' => Http::response($body, $status, ['Retry-After' => '7'])]);
            try {
                $this->client()->folders('k');
                $this->fail("no exception for $status");
            } catch (TayonException $e) {
                $this->assertSame($kind, $e->kind, "status $status");
                if ($kind === 'rate_limit') {
                    $this->assertSame(7, $e->retryAfter);
                }
            }
            Http::swap(new \Illuminate\Http\Client\Factory);
        }
    }

    public function test_upload_sends_multipart(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wi');
        file_put_contents($tmp, 'RIFF....WEBP');
        Http::fake(['*/api/v1/media' => Http::response(['success' => true, 'data' => ['item' => ['uid' => 'new1', 'folder' => ['uid' => 'f9', 'title' => 'WebImage']]]], 201)]);
        $item = $this->client()->upload('k', $tmp, 'pic.webp', null, 'WebImage', str_repeat('á', 130));
        $this->assertSame('new1', $item['uid']);
        Http::assertSent(fn (Request $r) => $r->isMultipart() && $r->method() === 'POST'
            && collect($r->data())->contains(fn ($p) => $p['name'] === 'folder_title' && $p['contents'] === 'WebImage')
            // Tayon caps titles at 100 characters
            && collect($r->data())->contains(fn ($p) => $p['name'] === 'title' && mb_strlen($p['contents']) === 100));
        unlink($tmp);
    }
}
