<?php

namespace App\Support;

/**
 * Public, indexable "marketing" pages: one URL per page and locale (hreflang alternates),
 * plus the robots policy for everything else. Copy lives in lang/{locale}/marketing.php.
 */
class Seo
{
    /** app locale => hreflang / og:locale */
    public const HREFLANG = ['en' => 'en', 'pt_BR' => 'pt-BR', 'es' => 'es'];

    public const OG_LOCALE = ['en' => 'en_US', 'pt_BR' => 'pt_BR', 'es' => 'es_ES'];

    /** page => [locale => path] */
    public const PAGES = [
        'home' => ['en' => '', 'pt_BR' => 'pt-br', 'es' => 'es'],
        'how' => ['en' => 'how-it-works', 'pt_BR' => 'pt-br/como-funciona', 'es' => 'es/como-funciona'],
        'jpg' => ['en' => 'jpg-to-webp', 'pt_BR' => 'pt-br/converter-jpg-para-webp', 'es' => 'es/convertir-jpg-a-webp'],
        'png' => ['en' => 'png-to-webp', 'pt_BR' => 'pt-br/converter-png-para-webp', 'es' => 'es/convertir-png-a-webp'],
        'resize' => ['en' => 'resize-image-for-website', 'pt_BR' => 'pt-br/redimensionar-imagem-para-site', 'es' => 'es/redimensionar-imagen-para-web'],
        'crop' => ['en' => 'crop-image-online', 'pt_BR' => 'pt-br/recortar-imagem-online', 'es' => 'es/recortar-imagen-online'],
        'overlay' => ['en' => 'darken-image-for-text', 'pt_BR' => 'pt-br/escurecer-imagem-para-texto', 'es' => 'es/oscurecer-imagen-para-texto'],
    ];

    public const USECASES = ['jpg', 'png', 'resize', 'crop', 'overlay'];

    /** built-in preset (App\Support\Presets) a use-case page starts with */
    public const USECASE_PRESETS = ['resize' => 'web', 'overlay' => 'darken'];

    /** Routes that may be crawled but should not be indexed. Everything else non-marketing is private. */
    protected const NOINDEX_FOLLOW = ['login', 'register', 'password.request'];

    public static function url(string $page, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $path = self::PAGES[$page][$locale] ?? self::PAGES[$page]['en'] ?? '';

        return url($path === '' ? '/' : $path);
    }

    /** The marketing page of the current request, or null. */
    public static function page(): ?string
    {
        return request()->route()?->defaults['seo_page'] ?? null;
    }

    /** hreflang => url, including x-default (English). */
    public static function alternates(string $page): array
    {
        $out = [];
        foreach (self::HREFLANG as $locale => $tag) {
            $out[$tag] = self::url($page, $locale);
        }
        $out['x-default'] = self::url($page, 'en');

        return $out;
    }

    public static function robots(): string
    {
        if (! config('app.indexable')) {
            return 'noindex, nofollow';
        }
        if (self::page()) {
            return 'index, follow, max-image-preview:large, max-snippet:-1';
        }

        return request()->routeIs(...self::NOINDEX_FOLLOW) ? 'noindex, follow' : 'noindex, nofollow';
    }

    public static function indexable(): bool
    {
        return config('app.indexable') && self::page() !== null;
    }

    /** ['title' => ..., 'description' => ...] for a page in the current locale. */
    public static function meta(string $page): array
    {
        return [
            'title' => trans("marketing.meta.$page.title"),
            'description' => trans("marketing.meta.$page.description"),
        ];
    }

    /** Short nav label of a page in the current locale. */
    public static function label(string $page): string
    {
        return trans("marketing.nav.$page");
    }

    /** Everything a crawler needs about the URLs: [url, alternates] for each page × locale. */
    public static function sitemap(): array
    {
        $rows = [];
        foreach (array_keys(self::PAGES) as $page) {
            foreach (array_keys(self::HREFLANG) as $locale) {
                $rows[] = ['url' => self::url($page, $locale), 'alternates' => self::alternates($page), 'page' => $page];
            }
        }

        return $rows;
    }

    /** schema.org graph for a marketing page. */
    public static function jsonLd(string $page): array
    {
        $locale = app()->getLocale();
        $home = self::url('home');
        $org = [
            '@type' => 'Organization',
            '@id' => 'https://tayon.ai/#organization',
            'name' => 'Tayon',
            'url' => 'https://tayon.ai',
            'logo' => asset('images/logo.png'),
        ];
        $app = [
            '@type' => 'WebApplication',
            '@id' => self::url('home', 'en').'#app',
            'name' => trans('marketing.app_name'),
            'alternateName' => ['Tayon WebImage', 'WebImage by Tayon', 'Tayon WebP Converter'],
            'url' => $home,
            'description' => trans('marketing.meta.home.description'),
            'applicationCategory' => 'MultimediaApplication',
            'operatingSystem' => 'Any (web browser)',
            'browserRequirements' => 'Requires JavaScript',
            'inLanguage' => array_values(self::HREFLANG),
            'isAccessibleForFree' => true,
            'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
            'featureList' => trans('marketing.features_list'),
            'publisher' => ['@id' => 'https://tayon.ai/#organization'],
            'image' => self::ogImage(),
        ];
        $meta = self::meta($page);
        $webpage = [
            '@type' => 'WebPage',
            '@id' => self::url($page).'#webpage',
            'url' => self::url($page),
            'name' => $meta['title'],
            'description' => $meta['description'],
            'inLanguage' => self::HREFLANG[$locale] ?? 'en',
            'isPartOf' => ['@type' => 'WebSite', '@id' => self::url('home', 'en').'#website', 'name' => trans('marketing.app_name'), 'url' => self::url('home', 'en')],
            'about' => ['@id' => self::url('home', 'en').'#app'],
        ];

        $graph = [$org, $app, $webpage];

        $faq = self::faq($page);
        if ($faq) {
            $graph[] = [
                '@type' => 'FAQPage',
                '@id' => self::url($page).'#faq',
                'mainEntity' => array_map(fn ($f) => [
                    '@type' => 'Question',
                    'name' => $f['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
                ], $faq),
            ];
        }

        if ($page !== 'home') {
            $graph[] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => trans('marketing.app_name'), 'item' => $home],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => self::label($page), 'item' => self::url($page)],
                ],
            ];
        }

        if (in_array($page, ['how', ...self::USECASES], true)) {
            $steps = $page === 'how' ? trans('marketing.home.steps') : trans("marketing.pages.$page.steps");
            $graph[] = [
                '@type' => 'HowTo',
                'name' => $page === 'how' ? trans('marketing.home.how_title') : trans("marketing.pages.$page.steps_title"),
                'step' => array_map(fn ($s, $i) => ['@type' => 'HowToStep', 'position' => $i + 1, 'name' => $s['t'], 'text' => $s['d']], $steps, array_keys($steps)),
            ];
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /** FAQ entries shown on a page ([q, a] list), or []. */
    public static function faq(string $page): array
    {
        $faq = match (true) {
            $page === 'home' => trans('marketing.home.faq'),
            $page === 'how' => trans('marketing.how.faq'),
            in_array($page, self::USECASES, true) => trans("marketing.pages.$page.faq"),
            default => [],
        };

        return is_array($faq) ? $faq : [];
    }

    /** A page on tayon.ai in the given locale (tayon.ai uses /pt-br/ and /es/ prefixes). */
    public static function tayonUrl(string $path = '', ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $prefix = ['pt_BR' => 'pt-br/', 'es' => 'es/'][$locale] ?? '';

        return 'https://tayon.ai/'.$prefix.ltrim($path, '/');
    }

    public static function ogImage(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $file = 'images/og-'.str_replace('_', '-', strtolower($locale)).'.png';

        return file_exists(public_path($file)) ? asset($file) : asset('images/og-en.png');
    }
}
