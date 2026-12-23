<?php

namespace App\Services;

/**
 * The one place that knows the shape of conversion settings. Everything coming from the browser
 * (batch settings, per-image overrides, presets) goes through normalize(), which clamps every
 * value and drops unknown keys, so ImageProcessor can trust its input.
 *
 * Coordinates of crop and overlays are fractions (0..1): crop is relative to the source image
 * after EXIF orientation and rotate/flip; overlays are relative to the final frame.
 */
class SettingsSchema
{
    public const RESIZE_MODES = ['none', 'width', 'height', 'fit', 'fill', 'exact', 'percent'];

    public const OVERLAY_TYPES = ['full', 'rect', 'square', 'rounded', 'circle', 'ellipse', 'gradient', 'vignette'];

    public const GRADIENT_DIRECTIONS = ['to-bottom', 'to-top', 'to-left', 'to-right'];

    /** aspect presets: key => [w, h, label, suggested output width or null] */
    public const ASPECTS = [
        'free' => [0, 0, 'Free', null],
        'original' => [0, 0, 'Original', null],
        '1:1' => [1, 1, '1:1 Square', null],
        '4:3' => [4, 3, '4:3', null],
        '3:2' => [3, 2, '3:2', null],
        '16:9' => [16, 9, '16:9', null],
        '9:16' => [9, 16, '9:16 Story', null],
        '4:5' => [4, 5, '4:5 Portrait', null],
        'og' => [1200, 630, 'Open Graph 1200×630', 1200],
        'twitter' => [1600, 900, 'X / Twitter 1600×900', 1600],
        'hero' => [1920, 1080, 'Hero 1920×1080', 1920],
        'blog' => [1200, 800, 'Blog 1200×800', 1200],
    ];

    public const SIZE_CHOICES = [320, 480, 640, 768, 1024, 1280, 1440, 1920, 2560];

    public static function defaults(): array
    {
        return [
            'resize' => ['mode' => 'none', 'width' => null, 'height' => null, 'percent' => 100, 'upscale' => false],
            'crop' => ['aspect' => 'original', 'rect' => null],
            'output' => ['quality' => 80, 'lossless' => false, 'strip' => true, 'target_kb' => null],
            'sizes' => [],
            'overlays' => [],
            'adjust' => ['brightness' => 0, 'contrast' => 0, 'saturation' => 0, 'grayscale' => false, 'blur' => 0, 'rotate' => 0, 'flip_h' => false, 'flip_v' => false],
            'background' => ['mode' => 'none', 'color' => '#ffffff'],
            'naming' => ['mode' => 'slug', 'custom' => ''],
        ];
    }

    public static function overlayDefaults(string $type = 'full'): array
    {
        return [
            'type' => $type,
            'x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0,
            'color' => '#000000',
            'opacity' => 40,
            'feather' => 0,
            'invert' => false,
            'radius' => 12,
            'direction' => 'to-bottom',
        ];
    }

    /** Merge per-image overrides over the batch settings (sections replace whole sub-keys). */
    public static function merge(array $base, ?array $overrides): array
    {
        $out = self::normalize($base);
        if (! $overrides) {
            return $out;
        }
        foreach (['crop', 'adjust', 'resize', 'output', 'background', 'naming'] as $k) {
            if (isset($overrides[$k]) && is_array($overrides[$k])) {
                $out[$k] = array_merge($out[$k], $overrides[$k]);
            }
        }
        if (array_key_exists('overlays', $overrides) && is_array($overrides['overlays'])) {
            $out['overlays'] = $overrides['overlays'];
        }

        return self::normalize($out);
    }

    public static function normalize(?array $in): array
    {
        $d = self::defaults();
        $in = is_array($in) ? $in : [];

        $r = (array) ($in['resize'] ?? []);
        $resize = [
            'mode' => in_array($r['mode'] ?? null, self::RESIZE_MODES, true) ? $r['mode'] : 'none',
            'width' => self::dim($r['width'] ?? null),
            'height' => self::dim($r['height'] ?? null),
            'percent' => self::int($r['percent'] ?? 100, 1, 400, 100),
            'upscale' => self::bool($r['upscale'] ?? false),
        ];
        // a mode without the dimensions it needs falls back to none
        $ok = match ($resize['mode']) {
            'width' => (bool) $resize['width'],
            'height' => (bool) $resize['height'],
            'fit' => $resize['width'] || $resize['height'],
            'fill', 'exact' => $resize['width'] && $resize['height'],
            default => true,
        };
        if (! $ok) {
            $resize['mode'] = 'none';
        }

        $c = (array) ($in['crop'] ?? []);
        $crop = [
            'aspect' => array_key_exists($c['aspect'] ?? '', self::ASPECTS) ? $c['aspect'] : 'original',
            'rect' => self::rect($c['rect'] ?? null),
        ];

        $o = (array) ($in['output'] ?? []);
        $target = $o['target_kb'] ?? null;
        $output = [
            'quality' => self::int($o['quality'] ?? 80, 1, 100, 80),
            'lossless' => self::bool($o['lossless'] ?? false),
            'strip' => self::bool($o['strip'] ?? true),
            'target_kb' => $target === null || $target === '' || (int) $target <= 0 ? null : self::int($target, 5, 20000),
        ];

        $sizes = collect((array) ($in['sizes'] ?? []))
            ->map(fn ($w) => (int) $w)
            ->filter(fn ($w) => $w >= 16 && $w <= config('webimage.max_output_side', 8000))
            ->unique()->sort()->values()->take((int) config('webimage.max_sizes', 6))->all();

        $overlays = [];
        foreach (array_slice((array) ($in['overlays'] ?? []), 0, (int) config('webimage.max_overlays', 5)) as $ov) {
            if (is_array($ov) && ($n = self::overlay($ov))) {
                $overlays[] = $n;
            }
        }

        $a = (array) ($in['adjust'] ?? []);
        $rotate = (int) ($a['rotate'] ?? 0);
        $adjust = [
            'brightness' => self::int($a['brightness'] ?? 0, -100, 100),
            'contrast' => self::int($a['contrast'] ?? 0, -100, 100),
            'saturation' => self::int($a['saturation'] ?? 0, -100, 100),
            'grayscale' => self::bool($a['grayscale'] ?? false),
            'blur' => self::int($a['blur'] ?? 0, 0, 30),
            'rotate' => in_array($rotate, [0, 90, 180, 270], true) ? $rotate : 0,
            'flip_h' => self::bool($a['flip_h'] ?? false),
            'flip_v' => self::bool($a['flip_v'] ?? false),
        ];

        $b = (array) ($in['background'] ?? []);
        $background = [
            'mode' => in_array($b['mode'] ?? null, ['none', 'color', 'blur'], true) ? $b['mode'] : 'none',
            'color' => self::color($b['color'] ?? '#ffffff', '#ffffff'),
        ];

        $nm = (array) ($in['naming'] ?? []);
        $naming = [
            'mode' => in_array($nm['mode'] ?? null, ['slug', 'original', 'custom'], true) ? $nm['mode'] : 'slug',
            'custom' => mb_substr(trim((string) ($nm['custom'] ?? '')), 0, 80),
        ];

        return compact('resize', 'crop', 'output', 'sizes', 'overlays', 'adjust', 'background', 'naming') + $d;
    }

    public static function overlay(array $ov): ?array
    {
        $type = in_array($ov['type'] ?? null, self::OVERLAY_TYPES, true) ? $ov['type'] : null;
        if (! $type) {
            return null;
        }
        $d = self::overlayDefaults($type);
        $rect = in_array($type, ['full', 'vignette'], true)
            ? ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0]
            : (self::rect($ov) ?? ['x' => 0.0, 'y' => 0.0, 'w' => 1.0, 'h' => 1.0]);

        return [
            'type' => $type,
            ...$rect,
            'color' => self::color($ov['color'] ?? $d['color'], $d['color']),
            'opacity' => self::int($ov['opacity'] ?? $d['opacity'], 0, 100, 40),
            'feather' => self::int($ov['feather'] ?? 0, 0, 50),
            'invert' => in_array($type, ['full', 'gradient', 'vignette'], true) ? false : self::bool($ov['invert'] ?? false),
            'radius' => self::int($ov['radius'] ?? $d['radius'], 0, 50),
            'direction' => in_array($ov['direction'] ?? null, self::GRADIENT_DIRECTIONS, true) ? $ov['direction'] : 'to-bottom',
        ];
    }

    /** Target aspect ratio (w/h) of a preset, or null for free/original. */
    public static function aspectRatio(string $aspect): ?float
    {
        [$w, $h] = self::ASPECTS[$aspect] ?? [0, 0];

        return $w && $h ? $w / $h : null;
    }

    /** Short human summary used on result cards and in admin. */
    public static function summary(array $s): array
    {
        $out = [];
        $r = $s['resize'];
        $out[] = match ($r['mode']) {
            'width' => __('Width :w px', ['w' => $r['width']]),
            'height' => __('Height :h px', ['h' => $r['height']]),
            'fit' => __('Fit :w×:h', ['w' => $r['width'] ?: '∞', 'h' => $r['height'] ?: '∞']),
            'fill' => __('Fill :w×:h', ['w' => $r['width'], 'h' => $r['height']]),
            'exact' => __('Exact :w×:h', ['w' => $r['width'], 'h' => $r['height']]),
            'percent' => $r['percent'].'%',
            default => __('Original size'),
        };
        if (! in_array($s['crop']['aspect'], ['original', 'free'], true) || $s['crop']['rect']) {
            $out[] = __('Crop').' '.($s['crop']['rect'] && $s['crop']['aspect'] === 'free' ? __('custom') : self::ASPECTS[$s['crop']['aspect']][2]);
        }
        $out[] = $s['output']['lossless'] ? __('Lossless') : __('Quality :q', ['q' => $s['output']['quality']]);
        if ($s['output']['target_kb']) {
            $out[] = '≤ '.$s['output']['target_kb'].' KB';
        }
        if ($s['overlays']) {
            $out[] = trans_choice(':count overlay|:count overlays', count($s['overlays']), ['count' => count($s['overlays'])]);
        }
        if ($s['sizes']) {
            $out[] = trans_choice(':count extra size|:count extra sizes', count($s['sizes']), ['count' => count($s['sizes'])]);
        }

        return $out;
    }

    protected static function rect($r): ?array
    {
        if (! is_array($r) || ! isset($r['w'], $r['h'])) {
            return null;
        }
        $x = self::frac($r['x'] ?? 0);
        $y = self::frac($r['y'] ?? 0);
        $w = min(self::frac($r['w']), 1 - $x);
        $h = min(self::frac($r['h']), 1 - $y);
        if ($w < 0.001 || $h < 0.001) {
            return null;
        }

        return ['x' => round($x, 6), 'y' => round($y, 6), 'w' => round($w, 6), 'h' => round($h, 6)];
    }

    protected static function frac($v): float
    {
        return is_numeric($v) ? max(0.0, min(1.0, (float) $v)) : 0.0;
    }

    protected static function dim($v): ?int
    {
        if ($v === null || $v === '' || ! is_numeric($v) || (int) $v <= 0) {
            return null;
        }

        return max(1, min((int) config('webimage.max_output_side', 8000), (int) $v));
    }

    protected static function int($v, int $min, int $max, ?int $default = null): int
    {
        return is_numeric($v) ? max($min, min($max, (int) round((float) $v))) : ($default ?? max($min, min($max, 0)));
    }

    protected static function bool($v): bool
    {
        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    protected static function color($v, string $fallback): string
    {
        $v = strtolower(trim((string) $v));

        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : $fallback;
    }
}
