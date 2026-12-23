# Public Pages

The public, indexable pages of WebImage: `App\Support\Seo` (pages, slugs per locale, labels, URLs, hreflang, JSON-LD helpers), `MarketingController`, the `marketing/*` views, the long-form copy in `lang/*/marketing.php`, how use-case pages embed the converter with a preset and the crawler files. Read it before adding or editing a public page or its copy.

---

## The 21 public URLs

Each page has one URL per locale. Routes are registered from `Seo::PAGES` at the top of `routes/web.php`: name `home` for the English home, `seo.{page}.{locale}` for the rest, with route defaults `seo_page` and `seo_locale`.

| Page | en | pt_BR | es |
|---|---|---|---|
| `home` | `/` | `/pt-br` | `/es` |
| `how` | `/how-it-works` | `/pt-br/como-funciona` | `/es/como-funciona` |
| `jpg` | `/jpg-to-webp` | `/pt-br/converter-jpg-para-webp` | `/es/convertir-jpg-a-webp` |
| `png` | `/png-to-webp` | `/pt-br/converter-png-para-webp` | `/es/convertir-png-a-webp` |
| `resize` | `/resize-image-for-website` | `/pt-br/redimensionar-imagem-para-site` | `/es/redimensionar-imagen-para-web` |
| `crop` | `/crop-image-online` | `/pt-br/recortar-imagem-online` | `/es/recortar-imagen-online` |
| `overlay` | `/darken-image-for-text` | `/pt-br/escurecer-imagem-para-texto` | `/es/oscurecer-imagen-para-texto` |

Live site: `https://webimage.tayon.app`. The crawler files `/sitemap.xml`, `/llms.txt`, `/llms-full.txt` and `/robots.txt` are public too, but not pages.

Nav labels (`marketing.nav.*`, English): Image to WebP converter, How it works, JPG to WebP, PNG to WebP, Resize images for websites, Crop images online, Darken images for text.

## `app/Support/Seo.php`

### Constants

| Constant | Value / meaning |
|---|---|
| `HREFLANG` | app locale → hreflang tag: `en` → `en`, `pt_BR` → `pt-BR`, `es` → `es`. Also the list of locales used by the sitemap |
| `OG_LOCALE` | app locale → `og:locale`: `en_US`, `pt_BR`, `es_ES` |
| `PAGES` | page key → [locale → path without leading slash]; `''` is `/` (table above) |
| `USECASES` | `['jpg', 'png', 'resize', 'crop', 'overlay']`: pages rendered by `marketing/usecase.blade.php` |
| `USECASE_PRESETS` | `['resize' => 'web', 'overlay' => 'darken']`: built-in preset (`App\Support\Presets`) the use-case page's converter starts with |
| `NOINDEX_FOLLOW` (protected) | `['login', 'register', 'password.request']` |

### Methods

| Method | Returns |
|---|---|
| `url($page, ?$locale)` | absolute URL of a page in a locale (default: current); unknown locale falls back to the English path |
| `page()` | the `seo_page` route default of the current request, or null (null = not a public page) |
| `alternates($page)` | `[hreflang => url]` for the 3 locales plus `x-default` (English) |
| `robots()` | meta robots value ([SEO.md](SEO.md)) |
| `indexable()` | `app.indexable` and a public page |
| `meta($page)` | `['title', 'description']` from `marketing.meta.{page}` in the current locale |
| `label($page)` | short nav label `marketing.nav.{page}` |
| `sitemap()` | 21 rows `['url', 'alternates', 'page']` (every page × every `HREFLANG` locale) |
| `jsonLd($page)` | the schema.org `@graph` ([SEO.md](SEO.md)) |
| `faq($page)` | `[['q', 'a'], …]` from `home.faq`, `how.faq` or `pages.{page}.faq`; `[]` otherwise |
| `tayonUrl($path = '', ?$locale)` | a tayon.ai URL with its locale prefix (`pt-br/`, `es/`, none for en), e.g. `tayonUrl('terms-of-use')`; used for the footer legal links and llms files |
| `ogImage(?$locale)` | `images/og-{en,pt-br,es}.png`, falling back to `og-en.png` |

## `app/Http/Controllers/MarketingController.php`

| Action | Route | Behaviour |
|---|---|---|
| `page()` | all 21 page routes | `Seo::page()` (default `home`) → view `marketing.home`, `marketing.how` or `marketing.usecase`, with `$page` |
| `batch(Batch)` | `GET /b/{batch:uuid}` (`batches.show`) | 404 unless the visitor owns it or is admin; view `converter.batch` (the converter loaded with that batch, `noindex, nofollow`) |
| `sitemap()` | `GET /sitemap.xml` | view `marketing.sitemap` with `Seo::sitemap()` and `lastmod` = date of the newest `lang/*/marketing.php`; `Content-Type: application/xml; charset=utf-8` |
| `llms()` | `GET /llms.txt` | `marketing.llms` with `full = false`, `text/plain; charset=utf-8` |
| `llmsFull()` | `GET /llms-full.txt` | `marketing.llms` with `full = true` |
| `text($body)` (protected) | — | plain-text response helper |

The locale comes from the URL, not from the controller: `SetLocale` reads the `seo_locale` default ([I18N.md](I18N.md)).

## Views: `resources/views/marketing/`

| View | Content |
|---|---|
| `home.blade.php` | `<livewire:converter />` (its hero prints the page's single `<h1>`: `marketing.home.h1` + `home.lead`), then `partials/home-content` |
| `partials/home-content.blade.php` | steps (`home.how_title`, `home.steps`), features grid (`home.features`: icon `i`, title `t`, text `d`), "fair use" box (`home.fair_title`, `fair_text`, link to `how`), FAQ, related links, CTA (`home.cta_title`, `cta_text`, scrolls to top) |
| `how.blade.php` | breadcrumbs, `<h1>` `how.h1`, `how.intro`, `how.sections` (`h` + paragraphs `p`), FAQ, CTA to home, related links. No converter |
| `usecase.blade.php` | breadcrumbs, hero with an icon per page (`$icons`), `<h1>` `pages.{page}.h1`, `intro`, then `<livewire:converter :hero="false" :initial="Seo::USECASE_PRESETS[$page] ?? null" />`, steps, article (`body_title`, `body`, link to `how`), FAQ, related links |
| `sitemap.blade.php` | XML urlset with `xhtml:link` alternates, `lastmod`, `changefreq monthly`, priority |
| `llms.blade.php` | Markdown for AI assistants, always in English (`trans(..., [], 'en')`): summary, website, price, maker, languages, features, pages, the other languages' page lists; `full` adds how it works, all FAQ and the use cases; otherwise a link to `/llms-full.txt`; legal links |
| `partials/steps.blade.php` | numbered `<ol>` from `[[t, d], …]` |
| `partials/faq.blade.php` | native `<details>` per question (first open), readable without JS |
| `partials/related.blade.php` | links to every other public page in the current locale |

The layout footer (`layouts/app.blade.php`) also links all 7 pages and the 3 language versions of the current page (on app pages, `route('locale', code)`, which stays on that page).

## How use-case pages embed the converter

`Converter::mount(?Batch $batch = null, bool $hero = true, ?string $initial = null)`:
- `hero = false` hides the converter's own hero, so the page's `<h1>` is the only one.
- `initial` is locked. When the visitor has no draft batch and no flashed `wi_settings`, the settings start from `Presets::builtIn($initial)`:
  - `/resize-image-for-website` → `web` (fit inside 1920×1920);
  - `/darken-image-for-text` → `darken` (a full-frame overlay at 40 % opacity).
- Other use cases (`jpg`, `png`, `crop`) start from `SettingsSchema::defaults()`.
- A visitor's unfinished draft batch always wins over the preset.

After converting from any public page, the converter redirects to `/b/{uuid}`. See [../converter/COMPONENT.md](../converter/COMPONENT.md) and [../converter/PRESETS.md](../converter/PRESETS.md).

## Copy: `lang/{en,pt_BR,es}/marketing.php`

All public-page text lives here (not in the JSON files), read with `trans('marketing.…')`. Top-level keys:

| Key | Shape | Used by |
|---|---|---|
| `app_name` | string ("Tayon WebImage") | head, JSON-LD, breadcrumbs, llms |
| `nav` | page → label | `Seo::label()`, footer, related links |
| `meta` | page → `title`, `description` (≤ 160 chars) | head, JSON-LD, llms |
| `features_list` | list of 13 strings | JSON-LD `featureList`, llms |
| `lang_offer` | string, e.g. "This page is also available in English" | language-offer banner ([I18N.md](I18N.md)) |
| `common` | `try`, `related`, `faq_title`, `read_more` | buttons and headings |
| `home` | `h1`, `lead`, `how_title`, `steps`, `features_title`, `features`, `fair_title`, `fair_text`, `faq`, `cta_title`, `cta_text` | converter hero, home content, `how` HowTo |
| `how` | `h1`, `intro`, `sections`, `faq` | how page, llms-full |
| `pages` | use case → `h1`, `intro`, `steps_title`, `steps`, `body_title`, `body`, `faq` | use-case pages, JSON-LD, llms-full |
| `llms` | `summary` | llms files |

The three files must have the **same shape** (same keys, same list lengths): `SeoTest::test_marketing_copy_has_the_same_shape_in_every_locale` fails otherwise. Editing any of them changes the sitemap `lastmod`.

## Checking the pages

```bash
php artisan test --filter=SeoTest
php artisan route:list --path=pt-br
curl -s https://webimage.tayon.app/sitemap.xml | grep -c '<loc>'    # 21
curl -s https://webimage.tayon.app/llms.txt | head
```
