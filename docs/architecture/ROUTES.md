# Routes

Every HTTP route in `routes/web.php` (50), grouped by area, plus the vendor routes, the artisan commands and the schedule in `routes/console.php`. Use it to find the handler of a URL and who may call it.

---

## Reading the tables

- Every route below runs the `web` middleware group: session, CSRF (POST), cookie encryption (not `wi_guest`), `EnsureGuestToken`, `SetLocale`, `EnsureNotBlocked`, `SeoHeaders` ([ARCHITECTURE.md](ARCHITECTURE.md#request-lifecycle)). The **Middleware** column lists only what is added on top.
- **Owner** means `isOwnedByVisitor()`: the signed-in user who owns the batch, or the browser whose `wi_guest` cookie matches `guest_token` ([../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md)). Non-owners get 404, not 403.
- Regenerate the list (read-only):

```bash
php artisan route:list --except-vendor -v
```

## Public marketing pages (21)

Built in a loop over `App\Support\Seo::PAGES`: one route per page and locale. Handler `MarketingController@page`, which reads `Seo::page()` and renders `marketing.home`, `marketing.how` or `marketing.usecase`. Each route carries the defaults `seo_page` and `seo_locale`; `SetLocale` uses `seo_locale` and stores it in the session. Access: everyone. Indexable (no `X-Robots-Tag`) when `app.indexable` is true.

| Page | Name pattern | en | pt_BR | es |
|------|--------------|----|-------|----|
| home | `home` (en), `seo.home.{pt_BR,es}` | `/` | `/pt-br` | `/es` |
| how | `seo.how.{locale}` | `/how-it-works` | `/pt-br/como-funciona` | `/es/como-funciona` |
| jpg | `seo.jpg.{locale}` | `/jpg-to-webp` | `/pt-br/converter-jpg-para-webp` | `/es/convertir-jpg-a-webp` |
| png | `seo.png.{locale}` | `/png-to-webp` | `/pt-br/converter-png-para-webp` | `/es/convertir-png-a-webp` |
| resize | `seo.resize.{locale}` | `/resize-image-for-website` | `/pt-br/redimensionar-imagem-para-site` | `/es/redimensionar-imagen-para-web` |
| crop | `seo.crop.{locale}` | `/crop-image-online` | `/pt-br/recortar-imagem-online` | `/es/recortar-imagen-online` |
| overlay | `seo.overlay.{locale}` | `/darken-image-for-text` | `/pt-br/escurecer-imagem-para-texto` | `/es/oscurecer-imagen-para-texto` |

Use `Seo::url($page, $locale)` to build these URLs, never `route()` with a hard-coded name. Details: [../seo-marketing/SEO.md](../seo-marketing/SEO.md).

## Crawler files (3)

| Method | URI | Name | Handler | Access |
|--------|-----|------|---------|--------|
| GET | `/sitemap.xml` | `sitemap` | `MarketingController@sitemap` | everyone; `application/xml`, 21 URLs with hreflang, `lastmod` = newest `lang/*/marketing.php` |
| GET | `/llms.txt` | `llms` | `MarketingController@llms` | everyone; `text/plain` |
| GET | `/llms-full.txt` | `llms.full` | `MarketingController@llmsFull` | everyone; `text/plain` |

`/robots.txt` is the static file `public/robots.txt` (no route).

## Converter and files (9)

| Method | URI | Name | Handler | Middleware | Access |
|--------|-----|------|---------|------------|--------|
| GET | `/b/{batch:uuid}` | `batches.show` | `MarketingController@batch` | — | owner or admin, else 404 |
| POST | `/b/{batch:uuid}/upload` | `batches.upload` | `UploadController@store` | `throttle:uploads` (120/min per user or IP, 1000/h per IP) | owner only; refused 403 when `HumanCheck::looksScripted()` or `HumanCheck::required()`; 410 when purged; 422 for limits and bad files |
| POST | `/human-check` | `human-check` | `HumanCheckController@store` | `throttle:20,1` | everyone; 403 when scripted, 422 when Turnstile refuses |
| GET | `/b/{batch:uuid}/zip` | `batches.zip` | `FileController@zip` | — | owner or admin; 404 when nothing is done; 410 when purged |
| GET | `/img/{image:uuid}/preview` | `images.preview` | `FileController@preview` | — | owner or admin; 410 when purged; `Cache-Control: private, max-age=3600` |
| GET | `/img/{image:uuid}/out/{output}` | `outputs.show` | `FileController@output` | `{output}` numeric | owner or admin; `?dl=1` → attachment; `private, max-age=600` |
| GET | `/history` | `history` | `Livewire\History\Index` | — | everyone (shows the visitor's own batches) |
| GET | `/fake-tayon/{file}` | `fake-tayon` | `FileController@fakeTayon` | `{file}` = `[a-z0-9_-]+\.(jpg\|png\|webp)` | only when `services.tayon.fake` is true, else 404 |
| GET | `/locale/{locale}` | `locale` | closure | — | everyone; stores `locale` in the session (and `users.locale`), then redirects to the same marketing page in that language (from the `Referer`), else back, else home |

## Promo images (1)

| Method | URI | Name | Handler | Access |
|--------|-----|------|---------|--------|
| GET | `/promo/{file}` | `promo.image` | closure | everyone; `{file}` = `[a-f0-9]{40}\.(jpg\|png\|webp\|gif)` from `storage/app/private/promos/`; `Cache-Control: public, max-age=31536000, immutable` |

## Authentication (6)

| Method | URI | Name | Handler | Middleware | Access |
|--------|-----|------|---------|------------|--------|
| GET | `/login` | `login` | `Livewire\Auth\Login` | `guest` | guests (users are sent to home) |
| GET | `/register` | `register` | `Livewire\Auth\Register` | `guest` | guests |
| GET | `/forgot-password` | `password.request` | `Livewire\Auth\ForgotPassword` | `guest` | guests |
| GET | `/reset-password/{token}` | `password.reset` | `Livewire\Auth\ResetPassword` | `guest` | guests |
| POST | `/logout` | `logout` | closure | `auth` | signed-in users; logs out, invalidates the session, redirects to `home` |
| GET | `/account` | `account` | `Livewire\Account\Profile` | `auth` | signed-in users |

The form actions themselves are Livewire calls (`POST /livewire/update`), protected by `ProtectsForm` and per-action rate limits ([../accounts/AUTH.md](../accounts/AUTH.md), [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md)).

## Tayon launch (3)

| Method | URI | Name | Handler | Middleware | Access |
|--------|-----|------|---------|------------|--------|
| GET | `/tayon/connect?code=` | `tayon.connect` | `TayonLaunchController@connect` | `PrivateNoReferrer`, `throttle:30,1` | everyone; exchanges the code with Tayon, signs in, redirects home |
| GET | `/tayon/link` | `tayon.link` | `Livewire\Auth\TayonLink` | `PrivateNoReferrer` | the browser with a pending link (confirm once) |
| GET | `/tayon/link/confirm/{user}/{nonce}` | `tayon.link.confirm` | `TayonLaunchController@confirmEmail` | `PrivateNoReferrer`, `throttle:30,1` | temporary signed URL (30 min), same browser session only |

No bot check, by design. See [../tayon-integration/LAUNCH.md](../tayon-integration/LAUNCH.md).

## Admin (7)

Group: prefix `/admin`, name prefix `admin.`, middleware `auth` + `admin` (`AdminOnly`: non-admins get 404).

| Method | URI | Name | Handler |
|--------|-----|------|---------|
| GET | `/admin` | `admin.dashboard` | `Livewire\Admin\Dashboard` |
| GET | `/admin/users` | `admin.users` | `Livewire\Admin\Users` |
| GET | `/admin/users/{user}` | `admin.users.show` | `Livewire\Admin\UserShow` |
| GET | `/admin/batches` | `admin.batches` | `Livewire\Admin\Batches` |
| GET | `/admin/batches/{batch}` | `admin.batches.show` | `Livewire\Admin\BatchShow` (by id, not uuid) |
| GET | `/admin/queue` | `admin.queue` | `Livewire\Admin\Queue` |
| GET | `/admin/promos` | `admin.promos` | `Livewire\Admin\Promos` |

See [../admin/ABOUT.md](../admin/ABOUT.md).

## Vendor routes (not in `routes/web.php`)

| Method | URI | Source |
|--------|-----|--------|
| GET | `/up` | Laravel health check (`bootstrap/app.php`) |
| POST | `/livewire/update` | Livewire component requests |
| POST | `/livewire/upload-file` | Livewire file uploads (used by the admin promo images) |
| GET | `/livewire/livewire.js`, `/livewire/livewire.min.js.map` | Livewire + Alpine script |
| GET | `/livewire/preview-file/{filename}` | Livewire temporary upload previews |
| GET, PUT | `/storage/{path}` | Laravel 12 `local` disk with `serve => true`; only answers signed temporary URLs |

## Console commands and schedule

Defined in `routes/console.php`.

| Command | What it does |
|---------|--------------|
| `webimage:make-admin {email} {--name=} {--password=}` | Finds the user by lower-cased email, or creates it (random 16-character password printed once when `--password` is not given), then sets `is_admin = true`, `status = active`. |
| `webimage:prune` | 0. Releases stuck work: in batches `queued`/`processing` with `updated_at` older than 6 h, images `queued`/`processing` with `updated_at` older than 6 h become `failed` and `refreshTotals()` runs. 1. For batches with `purged_at` null, `expires_at` in the past and status not `queued`/`processing`: deletes `Batch::dir()`, sets `images.path_original` and `outputs.path` to null, sets `purged_at` (rows stay for history and statistics). 2. Deletes batches with `file_count = 0` older than one day (empty drafts) one by one through Eloquent, so `Batch::deleting` removes their folders. 3. Deletes folders under `storage/app/private/{webimage.work_dir}` with no live batch and older than one hour. |
| `queue:prune-failed --hours=168` | Laravel: deletes failed jobs older than 7 days. |

| Schedule | Command |
|----------|---------|
| every 10 minutes, `withoutOverlapping()` | `webimage:prune` |
| daily | `queue:prune-failed --hours=168` |

The schedule runs from cron (`php artisan schedule:run` every minute). Run commands as the web server user (`nginx` here) so files keep the right owner:

```bash
runuser -u nginx -- php artisan webimage:prune
runuser -u nginx -- php artisan webimage:make-admin someone@example.com
```
