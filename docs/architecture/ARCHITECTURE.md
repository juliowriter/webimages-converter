# Architecture

How WebImage is built: the stack and versions, a map of every folder and class, the request lifecycle, and how pages, Livewire components, the queue worker and the scheduler fit together. Read this first when you need to find where something lives.

---

## Stack

| Layer | What | Version (composer.lock / server) |
|-------|------|----------------------------------|
| Language | PHP | 8.3 (`composer.json` requires `^8.2`) |
| Framework | `laravel/framework` | v12.73 (`^12.0`) |
| UI components | `livewire/livewire` with its bundled Alpine 3 | v3.8 (`^3.6`) |
| REPL | `laravel/tinker` | v2.11 |
| Image library | PHP `imagick` extension on ImageMagick 7.1 (Q16-HDRI) | imagick 3.8 |
| Database | MariaDB | — |
| Queue | Laravel `database` queue, worked by supervisor program `webimage-queue` | — |
| Cache / sessions | `file` recommended (`CACHE_STORE`, `SESSION_DRIVER` in `.env`); sessions encrypted | — |
| Front end | Bootstrap 4.6.2, jQuery, MDI icons, `public/css/theme.css`, `public/css/webimage.css`, `public/js/webimage.js`, Cropper.js 1.6.2, SweetAlert2, ApexCharts (admin dashboard only) | no build step |
| Tests | `phpunit/phpunit` 11.5, `mockery/mockery`, `laravel/pint` for style | — |

There is no Vite or npm build. `composer.json` has no `dev` script; its `setup` script runs `composer install`, copies `.env.example` to `.env` when missing, `key:generate` and `migrate --force` (no npm).

## Component diagram

```
                       Browser (Alpine + Livewire JS, webimage.js, Cropper.js)
                          │            │                 │                │
            GET pages     │   POST /livewire/update      │ POST /b/{uuid}/upload   GET /img/…, /b/{uuid}/zip
                          ▼            ▼                 ▼                ▼
 nginx ─► PHP-FPM ─► Laravel web middleware (session, CSRF, EnsureGuestToken, SetLocale, EnsureNotBlocked, SeoHeaders)
                          │            │                 │                │
              MarketingController   Livewire components  UploadController  FileController
              (Blade pages)         Converter, TayonPanel, (probe header,   (ownership check,
                          │         Auth/*, Admin/*, …     store file)      serve / ZIP, 410 when purged)
                          │            │                 │
                          │            ├── SettingsSchema (normalize) ── Limits / HumanCheck / TayonSession
                          │            ▼                 ▼
                          │        MariaDB: batches, images, outputs, presets, tayon_connections, jobs …
                          │            │
                          │            ▼   (database queue: previews, images, default)
                          │     supervisor `webimage-queue` ─► queue:work
                          │         MakePreview · ImportFromTayon ─► previews
                          │         ProcessImage ─► images          ── ImageProcessor (Imagick)
                          │         SaveToTayon ─► default          ── TayonMedia (TayonMediaClient | FakeTayonMedia)
                          │            │
                          │            ▼
                          │     storage/app/private/work/{batch uuid}/  (src/, previews, outputs)
                          │
  cron ─► schedule:run ─► webimage:prune (every 10 min), queue:prune-failed (daily)

  Outside services: Rexset (email), Cloudflare Turnstile, contact-api.tayon.ai (email check),
                    app.tayon.ai media API, Cloudflare CDN   → EXTERNAL-SERVICES.md
```

## Request lifecycle

### Bootstrap (`bootstrap/app.php`)

| Setting | Value |
|---------|-------|
| Routing | `web: routes/web.php`, `commands: routes/console.php`, health check `GET /up` |
| Proxies | `trustProxies(at: '*')` (Cloudflare and nginx in front) |
| Cookie encryption | all cookies except `wi_guest` (`encryptCookies(except: ['wi_guest'])`) |
| Appended to the `web` group, in order | `EnsureGuestToken`, `SetLocale`, `EnsureNotBlocked`, `SeoHeaders` |
| Alias | `admin` → `App\Http\Middleware\AdminOnly` |
| Unauthenticated redirect | `route('login')` |
| Authenticated user on a `guest` route | `Seo::url('home')` |
| Exceptions | default handler, nothing customised |

### Middleware

| Class | Runs on | What it does |
|-------|---------|--------------|
| `app/Http/Middleware/EnsureGuestToken.php` | every web request | Reads the `wi_guest` cookie; if missing or not a UUID, creates one (2 years, HttpOnly off, SameSite lax). Calls `Visitor::setGuestToken()`. |
| `app/Http/Middleware/SetLocale.php` | every web request | A marketing route's `seo_locale` default wins and is stored in the session. Otherwise: session `locale` → `users.locale` → `Accept-Language` (`browserLocale()`) → `en`. `LOCALES = en, pt_BR, es`. |
| `app/Http/Middleware/EnsureNotBlocked.php` | every web request | A user with `isBlocked()` is logged out, the session invalidated, and redirected to `login` with an error. |
| `app/Http/Middleware/SeoHeaders.php` | every web request | Adds `X-Robots-Tag: Seo::robots()` to every response that is not an indexable marketing page (skips `sitemap.xml`, `robots.txt`, `llms.txt`, `llms-full.txt`). |
| `app/Http/Middleware/AdminOnly.php` | alias `admin` | `abort_unless(user()->is_admin, 404)`: non-admins get 404, not 403. |

### Service provider (`app/Providers/AppServiceProvider.php`)

| Kind | Binding / setting |
|------|-------------------|
| Bind | `TayonMedia` → `FakeTayonMedia` when `services.tayon.fake` is true, else `new TayonMediaClient(services.tayon.api_url)` |
| Bind | `ImageProcessor` → `ImageProcessor::fromConfig()` (reads `webimage.max_side`, `max_pixels`, `imagick_memory`, `imagick_map`) |
| Boot | `URL::forceScheme('https')` when `app.url` starts with `https://` |
| Rate limiter `uploads` | 120/min per user id (or IP) and 1000/hour per IP. Used by `POST /b/{batch}/upload`. |
| Rate limiter `auth` | 10/min per IP. Defined but not referenced by any route. |

## How the pieces fit together

| Piece | How it works |
|-------|--------------|
| Public pages | `MarketingController@page` renders `marketing.home`, `marketing.how` or `marketing.usecase` for the 21 SEO URLs (7 pages × 3 locales, from `Seo::PAGES`). Home and use-case pages embed `<livewire:converter>`; use-case pages pass `:initial` from `Seo::USECASE_PRESETS` (`resize` → `web`, `overlay` → `darken`). See [../seo-marketing/PAGES.md](../seo-marketing/PAGES.md). |
| Batch page | `GET /b/{uuid}` → `MarketingController@batch` → `converter/batch.blade.php` → `<livewire:converter :batch>` (owner or admin only). |
| Full-page Livewire | `/history`, `/account`, `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` and every `/admin/*` route are Livewire components mounted directly by the router; each declares `#[Layout('layouts.app')]` or `#[Layout('layouts.auth')]`. |
| Converter | `App\Livewire\Converter` holds state only (settings, file grid, convert). Files go up one per request through `UploadController` (header probe, no decoding), which queues `MakePreview`. `convert()` normalizes settings, checks `HumanCheck` and `Limits`, then dispatches one `ProcessImage` per changed image and redirects to `/b/{uuid}` when not already there. See [../converter/COMPONENT.md](../converter/COMPONENT.md). |
| Queue worker | supervisor `webimage-queue` runs `queue:work database --queue=previews,images,default --tries=2 --timeout=130 --memory=512 --max-jobs=200` as `nginx` (one or more processes). See [../image-processing/JOBS.md](../image-processing/JOBS.md). |
| Scheduler | cron runs `php artisan schedule:run`; `routes/console.php` schedules `webimage:prune` every 10 minutes (without overlapping) and `queue:prune-failed --hours=168` daily. See [ROUTES.md](ROUTES.md#console-commands-and-schedule). |
| Files | Per batch under `storage/app/private/work/{batch uuid}/` (`Batch::dir()`); originals in `src/`. Promo images in `storage/app/private/promos/`. Fake Tayon library in `storage/app/fake-tayon/`. |
| Ownership | Guests own batches through `wi_guest` (`Visitor`, `OwnedByVisitor`); `GuestClaim` moves them to the account on login or sign-up. See [../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md). |

## Folder map: `app/`

### `app/Http/Controllers`

| Class | Purpose |
|-------|---------|
| `Controller` | Empty base controller. |
| `FileController` | Serves previews (`preview`), outputs (`output`, `?dl=1` for attachment), the batch ZIP (`zip`, stored not deflated) and fake Tayon samples (`fakeTayon`); `authorizeBatch()` checks owner or admin and returns 410 once purged. |
| `HumanCheckController` | `POST /human-check`: refuses scripted requests (403), verifies the Turnstile token with action `upload`, then `HumanCheck::markHuman()`. |
| `MarketingController` | Public pages (`page`), the batch page (`batch`), `sitemap`, `llms`, `llmsFull`. |
| `UploadController` | `POST /b/{uuid}/upload`: one file per request; ownership, scripted-UA check, human check, purge, batch size, file size, `ImageProcessor::probe()`, stores the file, queues `MakePreview`. |

### `app/Http/Middleware`

`AdminOnly`, `EnsureGuestToken`, `EnsureNotBlocked`, `SeoHeaders`, `SetLocale` (see the middleware table above).

### `app/Jobs`

| Class | Queue | Purpose |
|-------|-------|---------|
| `MakePreview` | `previews` | Oriented, small WebP preview for the editor and grid (`tries 2`, `timeout 60`). |
| `ImportFromTayon` | `previews` | Downloads one picked Tayon item into its batch, then queues `MakePreview` (`ShouldBeEncrypted`, `tries 3`, `timeout 90`). |
| `ProcessImage` | `config('webimage.queue')` = `images` | Converts one image with its effective settings; skips when `settings_hash` changed after dispatch (`tries 2`, `timeout 120`). |
| `SaveToTayon` | `default` | Uploads converted WebP files to the Tayon library; progress in cache key `tayon-save:{batch uuid}` (`ShouldBeEncrypted`, `tries 1`, `timeout 600`). |

### `app/Livewire`

| Class | Route / use | Purpose |
|-------|-------------|---------|
| `Converter` | embedded (home, use cases, `/b/{uuid}`) | The whole tool: grid, settings, editor saves, presets, convert, results. |
| `TayonPanel` | embedded in the converter | Tayon modal: connect, pick images, save outputs to a folder. |
| `History\Index` | `/history` | The visitor's batches; delete a batch. |
| `Account\Profile` | `/account` | Profile, password, saved Tayon connections, user presets, delete account. |
| `Auth\Login` | `/login` | Sign in (bot check; 6 failed tries per IP + email, 5-minute decay; `GuestClaim`). |
| `Auth\Register` | `/register` | Sign up (bot check, `EmailValidator`, 5 per hour per IP, `GuestClaim`). |
| `Auth\ForgotPassword` | `/forgot-password` | Sends the reset link through `RexsetMailer` (5 per hour per IP). |
| `Auth\ResetPassword` | `/reset-password/{token}` | Sets a new password. |
| `Admin\Dashboard` | `/admin` | Images per day, MB in/out, savings, feature usage, sources, top users (ApexCharts). |
| `Admin\Users` | `/admin/users` | User list, block toggle. |
| `Admin\UserShow` | `/admin/users/{user}` | One user: block, admin toggle, delete. |
| `Admin\Batches` | `/admin/batches` | All batches. |
| `Admin\BatchShow` | `/admin/batches/{batch}` | One batch; delete. |
| `Admin\Queue` | `/admin/queue` | Pending jobs per queue, failed jobs (retry, forget, flush), stuck images. |
| `Admin\Promos` | `/admin/promos` | Edit the two Tayon promo slots (HTML or images). |
| `Concerns\ProtectsForm` | trait | Honeypot `website`, minimum fill time, Turnstile; `passesBotCheck()`. |
| `Concerns\UsesTayonConnection` | trait | Connect / use / disconnect a Tayon Integration Key. |

### `app/Models`

| Class | Purpose |
|-------|---------|
| `User` | Account: `is_admin`, `status` (`isBlocked()`), `locale`; has batches, images, presets, tayonConnections. |
| `Batch` | A set of images with shared settings, owner, status, totals, `expires_at`/`purged_at`; `dir()`, `touchExpiry()`, `refreshTotals()`. |
| `Image` | One source file: status, overrides, `settings_hash`, paths; `effectiveSettings()`, `baseName()`, `previewPath()`. |
| `Output` | One WebP file (main or srcset width) of an image; `url()`, `absPath()`, `tayon_saved_uid`. |
| `Preset` | A user's saved settings preset. |
| `PromoSlot` | Promo box content per slot (`sidebar`, `home`), localized HTML or images. |
| `TayonConnection` | A saved, encrypted Tayon Integration Key; `maskedToken()`. |
| `AdminAction` | Audit log of admin actions (`AdminAction::log()`). |
| `Concerns\OwnedByVisitor` | `scopeOwnedByVisitor()`, `isOwnedByVisitor()`, `fillOwner()`. |

Details: [../database/MODELS.md](../database/MODELS.md), [../database/SCHEMA.md](../database/SCHEMA.md).

### `app/Services`

| Class | Purpose |
|-------|---------|
| `ImageProcessor` | The Imagick pipeline: `probe()`, `preview()`, `process()` ([../image-processing/PIPELINE.md](../image-processing/PIPELINE.md)). |
| `ImageProcessingException` | A failure whose message can be shown to the user. |
| `SettingsSchema` | Single source of truth for settings: `defaults()`, `normalize()`, `merge()`, `overlay()`, aspect presets ([../image-processing/SETTINGS.md](../image-processing/SETTINGS.md)). |
| `RexsetMailer` | All email, through the Rexset HTTP API. |
| `Security\Turnstile` | Cloudflare Turnstile verification; off without keys; fails open. |
| `Security\EmailValidator` | Sign-up email check: contact-api with a key, else a local PHP port. |
| `Tayon\TayonMedia` | Interface of the media library client. |
| `Tayon\TayonMediaClient` | Real HTTP client for `/api/v1/media*` on app.tayon.ai. |
| `Tayon\FakeTayonMedia` | Demo library in `storage/app/fake-tayon` (`TAYON_MEDIA_FAKE=true`). |
| `Tayon\TayonException` | Error with a `kind` (`auth`, `permission`, `rate_limit`, `unavailable`, `too_large`, `network`, `error`) and `retryAfter`. |

### `app/Support`

| Class | Purpose |
|-------|---------|
| `GuestClaim` | Moves a guest's batches to the account and extends their expiry. |
| `HumanCheck` | Session flag `wi_human_until` (180 min), `required()`, `isHuman()`, `looksScripted()`, `logBlocked()`. |
| `Limits` | Batch size, MB per file, hourly allowance (RateLimiter keys per user, or guest token + IP), retention. |
| `Presets` | Built-in presets (`all()`, `builtIn()`). |
| `Promo` | The two promo slots, breakpoints, default HTML, UTM links. |
| `Seo` | `PAGES`, URLs per locale, robots policy, meta, hreflang, JSON-LD, sitemap rows, `tayonUrl()`, `ogImage()`. |
| `TayonSession` | Which Integration Key is active (session key `tayon_token` or saved connection `tayon_connection_id`). |
| `Visitor` | Current user id or guest token (cookie `wi_guest`). |

## Folder map: everything else

| Path | Contents |
|------|----------|
| `routes/web.php` | All 50 app routes ([ROUTES.md](ROUTES.md)). |
| `routes/console.php` | `webimage:make-admin`, `webimage:prune`, the schedule. |
| `config/webimage.php` | Limits and processing defaults ([CONFIG.md](CONFIG.md)). |
| `database/migrations/` | Laravel's users, cache and jobs tables, `2026_11_20_000050_create_webimage_tables.php`, `2026_11_20_000100_create_promo_slots_table.php`. |
| `resources/icc/srgb.icc` | sRGB profile used by `ImageProcessor`. |
| `resources/data/disposable_domains.txt` | Disposable email domains for `EmailValidator`. |
| `lang/{en,pt_BR,es}/marketing.php` | Long-form copy of the public pages (same shape in all three). |
| `lang/pt_BR.json`, `lang/es.json` | Translations of every `__('English text')` string. |
| `lang/en/{auth,passwords,validation,pagination}.php`, `lang/{pt_BR,es}/{validation,pagination}.php` | Laravel framework strings. |
| `tests/` | PHPUnit suites ([../testing/TESTING.md](../testing/TESTING.md)). |

### `resources/views`

```
layouts/
  app.blade.php            sidebar + top bar + footer (all app pages)
  auth.blade.php           centred card (login, register, forgot, reset)
  partials/ head, navbar, topbar, scripts, theme-script
components/
  bot-protection.blade.php <x-bot-protection action="…" />
converter/
  batch.blade.php          /b/{uuid}: breadcrumb + <livewire:converter :batch>
emails/
  reset-password.blade.php
livewire/
  converter.blade.php, tayon-panel.blade.php
  account/profile  auth/{login,register,forgot-password,reset-password}  history/index
  admin/{dashboard,users,user-show,batches,batch-show,queue,promos}
marketing/
  home, how, usecase       public pages
  llms.blade.php           llms.txt and llms-full.txt
  sitemap.blade.php
  partials/ faq, home-content, related, steps
partials/
  editor.blade.php         the image editor modal (Alpine wiEditor, wire:ignore)
  picture-snippet.blade.php  <picture>/srcset snippet shown with results
  promo.blade.php          a promo slot
```

### `public/`

| Path | Contents |
|------|----------|
| `index.php`, `robots.txt`, `favicon.ico`, `site.webmanifest` | Front controller and crawler/browser files. |
| `assets/css/` | Stock `bootstrap.min.css` (4.6.2) and `materialdesignicons.min.css` (MDI 4.9.95). The base theme is `css/theme.css`. |
| `assets/js/` | `jquery.min.js`, `bootstrap.bundle.min.js`. |
| `assets/fonts/` | The MDI font (woff2, woff) and its licence. |
| `css/` | `theme.css` (base theme), `app-new-layout.css` (imports `app-contacts-list.css`), `app-dark-theme.css` (Tayon layout and dark theme), `webimage.css` (this app). |
| `js/webimage.js` | Uploader, editor, SVG overlay preview ([FRONTEND.md](FRONTEND.md)). |
| `plugins/` | `cropperjs/` (1.6.2), `sweet-alert2/`, `apexcharts/`. |
| `images/` | `logo.png`, favicons, `icon-192/512.png`, `og-en.png`, `og-pt-br.png`, `og-es.png`. |
