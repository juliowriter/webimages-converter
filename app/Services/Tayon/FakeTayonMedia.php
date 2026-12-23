<?php

namespace App\Services\Tayon;

use Illuminate\Support\Str;
use Imagick;
use ImagickDraw;
use ImagickPixel;

/**
 * Demo media library used until the Tayon API ships (TAYON_MEDIA_FAKE=true). Any key works
 * except "invalid". Sample images are generated once into storage/app/fake-tayon; uploads go to
 * storage/app/fake-tayon/uploads and show up in the "WebImage" folder (shared by everyone using the demo library).
 */
class FakeTayonMedia implements TayonMedia
{
    protected const FOLDERS = [
        'fold_uploads' => 'Uploads',
        'fold_landing' => 'Landing pages',
        'fold_products' => 'Products',
    ];

    /** name => [folder, width, height, ext, hue] */
    protected const SAMPLES = [
        'beach-sunset' => ['fold_uploads', 2400, 1600, 'jpg', 20],
        'team-photo' => ['fold_uploads', 1800, 1200, 'jpg', 210],
        'city-skyline' => ['fold_landing', 3000, 1500, 'jpg', 240],
        'hero-banner' => ['fold_landing', 2560, 1440, 'jpg', 280],
        'mountain-lake' => ['fold_landing', 2000, 1333, 'jpg', 160],
        'product-shoe' => ['fold_products', 1200, 1200, 'png', 0],
        'product-bag' => ['fold_products', 1400, 1400, 'png', 45],
        'product-watch' => ['fold_products', 1000, 1250, 'jpg', 190],
        'logo-badge' => ['fold_uploads', 800, 800, 'png', 260],
        'coffee-table' => ['fold_uploads', 1600, 1067, 'jpg', 30],
    ];

    protected function check(string $token): void
    {
        if (trim($token) === '' || strtolower(trim($token)) === 'invalid') {
            throw new TayonException(__('Tayon rejected this key. Check that it is an active Integration Key with API access.'), 'auth');
        }
    }

    public static function dir(): string
    {
        return config('services.tayon.fake_dir') ?: storage_path('app/fake-tayon');
    }

    public function me(string $token): array
    {
        $this->check($token);

        return [
            'account' => ['name' => 'Demo Store'],
            'can_read' => true,
            'can_upload' => true,
            'max_upload_bytes' => 8 * 1024 * 1024,
            'allowed_ext' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'],
        ];
    }

    public function folders(string $token): array
    {
        $this->check($token);
        $all = $this->all();
        $out = [];
        foreach (self::FOLDERS + $this->extraFolders() as $uid => $title) {
            $out[] = ['uid' => $uid, 'title' => $title, 'count' => count(array_filter($all, fn ($i) => $i['folder']['uid'] === $uid))];
        }

        return $out;
    }

    public function createFolder(string $token, string $title): array
    {
        $this->check($token);
        foreach (self::FOLDERS + $this->extraFolders() as $uid => $t) {
            if (mb_strtolower($t) === mb_strtolower(trim($title))) {
                return ['uid' => $uid, 'title' => $t, 'count' => 0];
            }
        }
        $uid = 'fold_'.Str::slug($title);
        $extra = $this->extraFolders();
        $extra[$uid] = trim($title);
        $this->write('folders.json', $extra);

        return ['uid' => $uid, 'title' => trim($title), 'count' => 0];
    }

    public function media(string $token, ?string $folderUid, string $search, int $page, int $perPage = 24): array
    {
        $this->check($token);
        $items = array_values(array_filter($this->all(), function ($i) use ($folderUid, $search) {
            return (! $folderUid || $i['folder']['uid'] === $folderUid)
                && ($search === '' || str_contains(mb_strtolower($i['title']), mb_strtolower($search)))
                && in_array($i['ext'], ['jpg', 'jpeg', 'png', 'webp'], true);
        }));
        $total = count($items);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $last);

        return [
            'items' => array_slice($items, ($page - 1) * $perPage, $perPage),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $last],
        ];
    }

    public function download(string $token, string $uid, string $dest, int $maxBytes): array
    {
        $this->check($token);
        $item = collect($this->all())->firstWhere('uid', $uid);
        if (! $item) {
            throw new TayonException(__('This image no longer exists in Tayon.'), 'not_found');
        }
        $src = self::dir().'/'.$item['file'];
        if (filesize($src) > $maxBytes) {
            throw new TayonException(__('This Tayon image is too large to import.'), 'too_large');
        }
        copy($src, $dest);

        return ['uid' => $uid, 'filename' => $item['title'].'.'.$item['ext'], 'mime' => $item['mime'], 'bytes' => filesize($dest)];
    }

    public function upload(string $token, string $path, string $filename, ?string $folderUid, ?string $folderTitle, ?string $title = null): array
    {
        $this->check($token);
        if (filesize($path) > 8 * 1024 * 1024) {
            throw new TayonException(__('This file is larger than Tayon accepts.'), 'too_large');
        }
        $folder = $folderUid
            ? ['uid' => $folderUid, 'title' => (self::FOLDERS + $this->extraFolders())[$folderUid] ?? 'Uploads']
            : $this->createFolder($token, TayonMediaClient::clip($folderTitle) ?? 'WebImage');
        @mkdir(self::dir().'/uploads', 0775, true);
        $uid = 'ima_'.Str::lower(Str::random(16));
        $file = 'uploads/'.$uid.'.webp';
        copy($path, self::dir().'/'.$file);
        [$w, $h] = @getimagesize(self::dir().'/'.$file) ?: [null, null];

        $uploads = $this->read('uploads.json');
        $item = [
            'uid' => $uid,
            'title' => TayonMediaClient::clip($title) ?? mb_substr(pathinfo($filename, PATHINFO_FILENAME), 0, TayonMediaClient::TITLE_MAX),
            'ext' => 'webp',
            'mime' => 'image/webp',
            'bytes' => filesize(self::dir().'/'.$file),
            'width' => $w,
            'height' => $h,
            'folder' => ['uid' => $folder['uid'], 'title' => $folder['title']],
            'file' => $file,
            'created_at' => now()->toIso8601String(),
        ];
        $uploads[] = $item;
        $this->write('uploads.json', $uploads);

        return $this->present($item);
    }

    // ------------------------------------------------------------------ data

    protected function all(): array
    {
        $this->ensureSamples();
        $items = [];
        $i = 0;
        foreach (self::SAMPLES as $name => [$folder, $w, $h, $ext]) {
            $items[] = $this->present([
                'uid' => 'ima_demo'.str_pad((string) ++$i, 4, '0', STR_PAD_LEFT),
                'title' => Str::headline($name),
                'ext' => $ext,
                'mime' => $ext === 'png' ? 'image/png' : 'image/jpeg',
                'bytes' => (int) @filesize(self::dir().'/'.$name.'.'.$ext),
                'width' => $w,
                'height' => $h,
                'folder' => ['uid' => $folder, 'title' => self::FOLDERS[$folder]],
                'file' => $name.'.'.$ext,
                'created_at' => now()->subDays(30 - $i)->toIso8601String(),
            ]);
        }
        foreach (array_reverse($this->read('uploads.json')) as $u) {
            if (is_file(self::dir().'/'.$u['file'])) {
                array_unshift($items, $this->present($u));
            }
        }

        return $items;
    }

    protected function present(array $i): array
    {
        $i['url'] = route('fake-tayon', str_replace('uploads/', 'uploads-', $i['file']));
        $i['thumb_url'] = $i['url'];

        return $i;
    }

    protected function extraFolders(): array
    {
        return $this->read('folders.json');
    }

    protected function read(string $file): array
    {
        $p = self::dir().'/'.$file;

        return is_file($p) ? (json_decode((string) file_get_contents($p), true) ?: []) : [];
    }

    protected function write(string $file, array $data): void
    {
        @mkdir(self::dir(), 0775, true);
        file_put_contents(self::dir().'/'.$file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Generate colourful sample "photos" once (plasma + shapes), so the picker has something to show. */
    protected function ensureSamples(): void
    {
        $dir = self::dir();
        @mkdir($dir, 0775, true);
        foreach (self::SAMPLES as $name => [, $w, $h, $ext, $hue]) {
            $path = "$dir/$name.$ext";
            if (is_file($path)) {
                continue;
            }
            mt_srand(crc32($name));
            $im = new Imagick;
            $im->setOption('plasma:seed', (string) crc32($name));
            $im->newPseudoImage((int) ($w / 4), (int) ($h / 4), 'plasma:fractal');
            $im->resizeImage($w, $h, Imagick::FILTER_LANCZOS, 1);
            $im->gaussianBlurImage(0, 6);
            $im->modulateImage(100, 140, 100 + ($hue / 3.6 - 50));
            $d = new ImagickDraw;
            $d->setFillColor(new ImagickPixel('rgba(255,255,255,0.35)'));
            $d->circle($w * 0.68, $h * 0.42, $w * 0.68 + min($w, $h) * 0.18, $h * 0.42);
            $d->setFillColor(new ImagickPixel('rgba(0,0,0,0.25)'));
            $d->rectangle(0, $h * 0.78, $w, $h);
            $im->drawImage($d);
            $im->setImageFormat($ext === 'png' ? 'png' : 'jpeg');
            $im->setImageCompressionQuality(88);
            $im->writeImage($path);
            $im->clear();
        }
    }
}
