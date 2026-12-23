# SEO and Marketing

The public, indexable pages of WebImage in three languages, how they are made discoverable by search engines and AI assistants, and how the app chooses and switches languages.

## Documents

| Document | Description |
|----------|-------------|
| [SEO.md](SEO.md) | Indexable vs private (meta robots, `SeoHeaders` `X-Robots-Tag`, `APP_INDEXABLE`), head tags (canonical, hreflang, Open Graph, Twitter), the JSON-LD graph, robots.txt, sitemap, llms files, OG images, adding a page, `SeoTest` |
| [PAGES.md](PAGES.md) | Table of all 21 public URLs; `Seo` every constant and method (`PAGES`, `HREFLANG`, `USECASE_PRESETS`, `url()`, `page()`, `tayonUrl()`…); `MarketingController` actions (page, batch, sitemap, llms, llmsFull); `marketing/*` views; `lang/*/marketing.php` keys; use-case pages embedding the converter with a preset |
| [I18N.md](I18N.md) | `SetLocale` (`LOCALES`, URL locale, session/user locale, `browserLocale()`), `GET /locale/{locale}`, `pt_BR.json`/`es.json` rules (every `__()` string, identical placeholders), `TranslationsTest` and a check script, `marketing.php` same-shape test, language-offer banner, top bar / mobile drawer / footer language links, adding a locale |

## Quick Reference
- 7 pages × 3 locales = 21 URLs; English at `/`, Portuguese under `/pt-br`, Spanish under `/es`.
- Only public pages are indexable, and only with `APP_ENV=production` (or `APP_INDEXABLE=true`).
- Public-page copy: `lang/{en,pt_BR,es}/marketing.php` (same shape, tested); app strings: `__()` + `lang/pt_BR.json` and `lang/es.json`.
- Crawlers (Googlebot, Bingbot, GPTBot, ClaudeBot, PerplexityBot) must get 200: do not put a bot challenge in front of public pages.
