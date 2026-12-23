<?php

namespace App\Support;

use App\Services\SettingsSchema;

/** Built-in quick presets, available to everyone (accounts can also save their own). */
class Presets
{
    public static function all(): array
    {
        $d = SettingsSchema::defaults();
        $grad = SettingsSchema::overlayDefaults('gradient');

        return [
            'web' => [
                'label' => __('Web optimized'),
                'hint' => __('Longest side up to 1920 px, quality 80'),
                'icon' => 'mdi-web',
                'settings' => array_replace_recursive($d, ['resize' => ['mode' => 'fit', 'width' => 1920, 'height' => 1920]]),
            ],
            'blog' => [
                'label' => __('Blog image'),
                'hint' => __('1200×800, quality 80, extra sizes'),
                'icon' => 'mdi-post-outline',
                'settings' => array_replace_recursive($d, ['crop' => ['aspect' => 'blog'], 'sizes' => [480, 768]]),
            ],
            'hero' => [
                'label' => __('Hero banner with text'),
                'hint' => __('1920×1080, dark gradient at the bottom'),
                'icon' => 'mdi-image-filter-hdr',
                'settings' => array_replace_recursive($d, [
                    'crop' => ['aspect' => 'hero'],
                    'sizes' => [768, 1280],
                ]),
                'overlays' => [array_merge($grad, ['y' => 0.35, 'h' => 0.65, 'opacity' => 75])],
            ],
            'darken' => [
                'label' => __('Darken for text'),
                'hint' => __('40% black overlay over the whole image'),
                'icon' => 'mdi-brightness-4',
                'settings' => $d,
                'overlays' => [array_merge(SettingsSchema::overlayDefaults('full'), ['opacity' => 40])],
            ],
            'og' => [
                'label' => __('Social share (Open Graph)'),
                'hint' => __('1200×630 for link previews'),
                'icon' => 'mdi-share-variant',
                'settings' => array_replace_recursive($d, ['crop' => ['aspect' => 'og'], 'output' => ['target_kb' => 300]]),
            ],
            'thumb' => [
                'label' => __('Square thumbnail'),
                'hint' => __('400×400, quality 75'),
                'icon' => 'mdi-crop-square',
                'settings' => array_replace_recursive($d, ['crop' => ['aspect' => '1:1'], 'resize' => ['mode' => 'fill', 'width' => 400, 'height' => 400], 'output' => ['quality' => 75]]),
            ],
            'product' => [
                'label' => __('Product photo'),
                'hint' => __('1000×1000 on white, no crop'),
                'icon' => 'mdi-shopping-outline',
                'settings' => array_replace_recursive($d, ['resize' => ['mode' => 'fit', 'width' => 1000, 'height' => 1000], 'background' => ['mode' => 'color', 'color' => '#ffffff'], 'output' => ['quality' => 85]]),
            ],
            'lossless' => [
                'label' => __('Lossless (logos, screenshots)'),
                'hint' => __('Original size, no quality loss'),
                'icon' => 'mdi-diamond-stone',
                'settings' => array_replace_recursive($d, ['output' => ['lossless' => true]]),
            ],
        ];
    }

    /** One preset with its overlays folded into the settings. */
    public static function builtIn(string $key): ?array
    {
        $p = self::all()[$key] ?? null;
        if (! $p) {
            return null;
        }
        if (isset($p['overlays'])) {
            $p['settings']['overlays'] = $p['overlays'];
        }

        return $p;
    }
}
