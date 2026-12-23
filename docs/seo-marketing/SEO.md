# SEO and AI Discoverability

How WebImage gets found by search engines and AI assistants: robots rules, the `<head>` tags (meta, canonical, hreflang, Open Graph, JSON-LD), noindex rules for app pages, crawl files and OG images. Read it before you change a public page, the head partial, `SeoHeaders` or `robots.txt`.

---

## Indexable vs private

Only the 21 public URLs (7 pages × 3 locales, [PAGES.md](PAGES.md)) are indexable. A request is "a marketing page" when its route has the `seo_page` default (`Seo::page()`).

| Request | Meta robots + `X-Robots-Tag` |
|---|---|
| Public page, `app.indexable` true | meta `index, follow, max-image-preview:large, max-snippet:-1`; **no** `X-Robots-Tag` |
| `login`, `register`, `password.request` (`Seo::NOINDEX_FOLLOW`) | `noindex, follow` |
| Everything else: `/b/{uuid}`, `/img/…`, `/history`, `/account`, `/admin/*`, `/reset-password/*`, Livewire and JSON responses | `noindex, nofollow` |
| Any request when `app.indexable` is false | `noindex, nofollow` |

- `Seo::robots()` computes the value; `layouts/partials/head.blade.php` prints it as `<meta name="robots">`.
- `App\Http\Middleware\SeoHeaders` (appended to the `web` group) sets `X-Robots-Tag: Seo::robots()` on every response that is not indexable, unless the response already has one or the path is `sitemap.xml`, `robots.txt`, `llms.txt` or `llms-full.txt`. This also covers non-HTML responses (files, ZIPs, JSON) that have no meta tag.
- `config('app.indexable')` = env `APP_INDEXABLE`, default `APP_ENV === 'production'`. Only production is indexable.

## `<head>`: `resources/views/layouts/partials/head.blade.php`

Used by both `layouts/app.blade.php` and `layouts/auth.blade.php`. `<html lang>` is the app locale with `_` → `-` (`pt-BR`).

| Tag | Public page | Other pages |
|---|---|---|
| `<title>` | `marketing.meta.{page}.title` | `{$title} · WebImage · Tayon` (or `WebImage · Tayon`) |
| `<meta name="description">` | `marketing.meta.{page}.description` (≤ 160 chars, tested) | a generic translated description |
| `<meta name="robots">` | see above | see above |
| `<link rel="canonical">` | `Seo::url($page)` in the current locale | none |
| `<link rel="alternate" hreflang>` | `en`, `pt-BR`, `es`, `x-default` (English) from `Seo::alternates()` | none |
| Open Graph | `og:type website`, `og:site_name`, `og:title`, `og:description`, `og:url`, `og:image` (1200×630, `og:image:alt`), `og:locale` (`Seo::OG_LOCALE`) + `og:locale:alternate` for the other two | same, without alternates, `og:url` = current URL |
| Twitter | `summary_large_image`, title, description, image | same |
| JSON-LD | `Seo::jsonLd($page)` in `<script type="application/ld+json">` (`JSON_HEX_TAG`) | none |

Also: `theme-color` `#0f1220`, `application-name`, apple-touch icon, `site.webmanifest`, favicons (`?v=3`), and the CSS with `?v={asset_version}`.

## JSON-LD graph (`Seo::jsonLd()`)

| Node | On | Content |
|---|---|---|
| `Organization` | all public pages | `@id https://tayon.ai/#organization`, name Tayon, logo `images/logo.png` |
| `WebApplication` | all | `@id {home en}#app`, name `marketing.app_name`, alternate names (Tayon WebImage, WebImage by Tayon, Tayon WebP Converter), `MultimediaApplication`, `isAccessibleForFree`, free `Offer` (0 USD), `featureList` = `marketing.features_list`, `inLanguage` the 3 tags, image = OG image |
| `WebPage` | all | `@id {url}#webpage`, title, description, `inLanguage`, `isPartOf` the `WebSite` (`{home en}#website`), `about` the app |
| `FAQPage` | pages with FAQ (all 7) | from `Seo::faq($page)` |
| `BreadcrumbList` | all but home | app name → page label |
| `HowTo` | `how` + the 5 use cases | `marketing.home.steps` for `how`, `marketing.pages.{page}.steps` for use cases |

The FAQ and steps in the JSON-LD come from the same translation arrays the page renders, so they never disagree with the visible text.

## Crawl files

| URL | Source | Notes |
|---|---|---|
| `/robots.txt` | static `public/robots.txt` (served by nginx) | `Allow: /`; disallows `/b/`, `/img/`, `/fake-tayon/`, `/history`, `/account`, `/admin`, `/livewire/`, `/locale/`; repeats the same rules in a group naming the AI and search crawlers explicitly (GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-SearchBot, Claude-User, PerplexityBot, Perplexity-User, Google-Extended, Applebot-Extended, Applebot, Bingbot, meta-externalagent, xAI-Bot, CCBot) so zone-level defaults don't shadow them; `Sitemap:` line |
| `/sitemap.xml` | `MarketingController::sitemap()` + `marketing/sitemap.blade.php` | 21 `<url>`, each with all `xhtml:link` alternates; `lastmod` = newest mtime of `lang/*/marketing.php`; `changefreq monthly`; priority 1.0 for home, 0.8 otherwise |
| `/llms.txt` | `MarketingController::llms()` | short English summary, features, all pages in 3 languages, legal links |
| `/llms-full.txt` | `MarketingController::llmsFull()` | adds how it works, FAQ and every use case |

Both llms files are rendered from `marketing/llms.blade.php` and the same translations, so they can't drift from the pages. Details in [PAGES.md](PAGES.md).

## OG images

- `public/images/og-en.png`, `og-pt-br.png`, `og-es.png` (1200×630). `Seo::ogImage()` picks the current locale's file and falls back to `og-en.png`.
- Social networks cache them: the URLs have no version, so an old image may stay until they re-scrape.

## Bot protection does not touch SEO

Turnstile and the heuristics guard only actions (sign-up, sign-in, password reset, a guest's first upload or conversion, upload requests). Page views are never challenged and the Turnstile script is not in the page HTML. `BotProtectionTest::test_public_pages_never_load_turnstile` checks this. Details: [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md).

## Adding a public page

1. Add the page to `Seo::PAGES` with a path for each locale (and to `Seo::USECASES` if it is a use case; optional preset in `Seo::USECASE_PRESETS`).
2. Add its copy to `lang/{en,pt_BR,es}/marketing.php`: `nav.<key>`, `meta.<key>` (title, description ≤ 160) and, for a use case, `pages.<key>` (h1, intro, steps_title, steps, body_title, body, faq). Same shape in all three files.
3. Add an icon for it in `marketing/usecase.blade.php` (`$icons`), checking the MDI name exists in `public/assets/css/materialdesignicons.min.css`.
4. Run the tests; routes, sitemap, llms files, footer and related links pick it up automatically.

```bash
php artisan test --filter=SeoTest
```


## Tests: `tests/Feature/SeoTest.php`

| Test | Checks |
|---|---|
| `test_marketing_page_is_indexable_and_localized` (21 cases) | 200, no `X-Robots-Tag`, `<html lang>`, meta robots `index, follow`, canonical, 4 hreflang tags, title, description ≤ 160, JSON-LD parses with `WebApplication` + `FAQPage`, exactly one `<h1>` |
| `test_marketing_url_sets_session_locale` | `/pt-br` and `/es/como-funciona` set the session locale |
| `test_private_pages_are_noindex` | `/history` → `noindex, nofollow`; `/login` → `noindex, follow` |
| `test_nothing_is_indexable_when_disabled` | `app.indexable` false → noindex everywhere |
| `test_sitemap_lists_every_page_and_locale` | XML type, 21 URLs, `pt-BR` alternates |
| `test_llms_files` | headings and links in both files |
| `test_locale_switch_from_marketing_page_goes_to_alternate` | `/locale/es` from `/how-it-works` → `/es/como-funciona` |
| `test_marketing_copy_has_the_same_shape_in_every_locale` | `marketing.php` structure identical in the 3 locales |
