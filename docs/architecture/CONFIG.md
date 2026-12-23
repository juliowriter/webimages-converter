# Configuration

Every WebImage setting: the keys of `config/webimage.php`, the service keys in `config/services.php`, `app.asset_version` and `app.indexable`, the session, queue and cache drivers, and the `.env` keys. Use it when changing a limit, wiring a service key or bumping the asset version.

---

## Rules

- Read settings with `config('…')`, never `env()` outside `config/`: production runs `config:cache`, which makes `env()` return null in app code.
- `.env` exists only on each server and is never committed.
- After editing `.env` or `config/*.php` in production: `php artisan config:cache`, then `php artisan queue:restart` (workers keep the old config in memory). Without a config cache only `queue:restart` is needed.
- Secrets (`APP_KEY`, `DB_PASSWORD`, `REXSET_EMAIL_API_KEY`, `TURNSTILE_SECRET_KEY`, `TAYON_EMAIL_API_KEY`) live only in `.env`. Never commit or print them.

## `config/webimage.php`

| Key | Env var | Default | Used by |
|-----|---------|---------|---------|
| `limits.guest.max_files` | `WI_GUEST_MAX_FILES` | `10` | `Limits::maxFiles()`, `UploadController` |
| `limits.guest.max_mb` | `WI_GUEST_MAX_MB` | `15` | `Limits::maxMb()` / `maxBytes()` |
| `limits.guest.per_hour` | `WI_GUEST_PER_HOUR` | `20` | `Limits::perHour()` |
| `limits.guest.retention_minutes` | `WI_GUEST_RETENTION` | `60` | `Limits::retentionMinutes()` → `Batch::touchExpiry()` |
| `limits.user.max_files` | `WI_USER_MAX_FILES` | `50` | as above, for accounts |
| `limits.user.max_mb` | `WI_USER_MAX_MB` | `25` | as above |
| `limits.user.per_hour` | `WI_USER_PER_HOUR` | `50` | as above |
| `limits.user.retention_minutes` | `WI_USER_RETENTION` | `1440` | as above |
| `limits.tayon_per_hour` | — | `null` (no hourly limit) | `Limits::perHour()` when `TayonSession::connected()` |
| `max_side` | — | `12000` | `ImageProcessor` guard: longest source side |
| `max_pixels` | — | `50_000_000` | `ImageProcessor` guard: source pixel count |
| `max_output_side` | — | `8000` | `SettingsSchema` clamps for resize dimensions and sizes |
| `max_overlays` | — | `5` | `SettingsSchema::normalize()` |
| `max_sizes` | — | `6` | `SettingsSchema` (srcset widths), converter UI |
| `imagick_memory` | — | `256 MB` (bytes) | Imagick resource limit per process |
| `imagick_map` | — | `512 MB` (bytes) | Imagick resource limit per process |
| `min_form_seconds` | `WI_MIN_FORM_SECONDS` | `2` | `ProtectsForm`: minimum seconds between render and submit |
| `email_mx_check` | `WI_EMAIL_MX_CHECK` | `true` | `EmailValidator` MX lookups (off in tests) |
| `queue` | `WI_QUEUE` | `images` | queue name of `ProcessImage`; must stay in the worker's `--queue=previews,images,default` list |
| `work_dir` | — | `work` | batch folders under `storage/app/private/` |

Details of the limits: [../accounts/LIMITS.md](../accounts/LIMITS.md). Settings bounds: [../image-processing/SETTINGS.md](../image-processing/SETTINGS.md).

## `config/services.php` (WebImage keys)

| Key | Env var | Default | Purpose |
|-----|---------|---------|---------|
| `tayon.api_url` | `TAYON_MEDIA_API_URL` | `https://app.tayon.ai` | Base URL of the Tayon media API (`TayonMediaClient`) |
| `tayon.fake` | `TAYON_MEDIA_FAKE` | `false` | `true` binds `FakeTayonMedia` and enables `/fake-tayon/{file}` |
| `tayon.max_download_mb` | `TAYON_MEDIA_MAX_MB` | `8` | Largest Tayon file `ImportFromTayon` downloads |
| `tayon.fake_dir` | `TAYON_MEDIA_FAKE_DIR` | `storage_path('app/fake-tayon')` | Folder of the demo library, read by `FakeTayonMedia::dir()`; the tests point it at `storage/framework/testing/fake-tayon` |
| `turnstile.site_key` | `TURNSTILE_SITE_KEY` | empty | Cloudflare Turnstile; both keys empty = Turnstile off |
| `turnstile.secret_key` | `TURNSTILE_SECRET_KEY` | empty | |
| `tayon_email.url` | `TAYON_EMAIL_API_URL` | `https://contact-api.tayon.ai` | Email validation API |
| `tayon_email.key` | `TAYON_EMAIL_API_KEY` | empty | Empty = local checks only |
| `rexset.url` | `REXSET_EMAIL_API_URL` | `https://send.rexset.com/send.php` | Rexset API; the base URL also works (`RexsetMailer::endpoint()` appends `/send.php`) |
| `rexset.key` | `REXSET_EMAIL_API_KEY` | empty | Empty = emails are logged as not sent |
| `rexset.from` | `MAIL_FROM_ADDRESS` | `webimage-notifications@tayon.app` | Sender address |
| `rexset.from_name` | `MAIL_FROM_NAME` | `Tayon WebImage` | Sender name |

`postmark`, `resend`, `ses` and `slack` are Laravel skeleton entries and are not used.

## `config/app.php` (WebImage keys)

| Key | Env var | Default | Purpose |
|-----|---------|---------|---------|
| `indexable` | `APP_INDEXABLE` | `true` only when `APP_ENV=production` | When false, every response gets `noindex, nofollow` (`Seo::robots()`). |
| `asset_version` | `ASSET_VERSION` | `'15'` | Appended as `?v=` to `bootstrap.min.css`, `materialdesignicons.min.css`, `bootstrap.bundle.min.js`, `theme.css`, `app-new-layout.css`, `app-dark-theme.css`, `webimage.css` and `webimage.js` |
| `url` | `APP_URL` | `http://localhost` | An `https://` URL makes `AppServiceProvider` force https links |

### Bumping `asset_version`

Cloudflare caches static files by full URL, including `?v=`. A release that changes any of the versioned CSS or JS files must raise the default in `config/app.php`, or visitors keep the old file. Keep `ASSET_VERSION` unset in `.env` so the default is the single switch:

```php
// config/app.php
'asset_version' => env('ASSET_VERSION', '15'),
```

Files loaded without `?v=` (SweetAlert2, Cropper.js, jQuery, ApexCharts) are third-party and never change in place.

## Drivers

| Concern | Config | Env var | Config default | `.env.example` | Tests (`phpunit.xml`) |
|---------|--------|---------|----------------|------------|-----------------------|
| Database | `database.default` | `DB_CONNECTION` | `sqlite` | `sqlite` | `sqlite`, `:memory:` |
| Queue | `queue.default` | `QUEUE_CONNECTION` | `database` | `database` | `sync` |
| Queue table / retry | `queue.connections.database` | `DB_QUEUE_TABLE`, `DB_QUEUE_RETRY_AFTER` | `jobs`, `660` s (longer than the longest job timeout, `SaveToTayon` 600 s, so a running job is never handed to a second worker) | not set | — |
| Failed jobs | `queue.failed.driver` | `QUEUE_FAILED_DRIVER` | `database-uuids` (`failed_jobs`) | not set | — |
| Cache | `cache.default` | `CACHE_STORE` | `database` | `database` | `array` |
| Session | `session.driver` | `SESSION_DRIVER` | `database` | `database` | `array` |
| Session encryption | `session.encrypt` | `SESSION_ENCRYPT` | `false` | `true` | — |
| Session lifetime | `session.lifetime` | `SESSION_LIFETIME` | `120` min | `120` | — |
| Session cookie | `session.cookie` | `SESSION_COOKIE` | `webimage-session` (slug of `APP_NAME`) | — | — |
| Mail | `mail.default` | `MAIL_MAILER` | `log` | `log` | `array` |
| Logs | `logging.default` | `LOG_CHANNEL`, `LOG_STACK` | `stack` → `single` | `stack` / `single` | — |

The cache store backs `Limits` (hourly counters via `RateLimiter`), the auth rate limits, `SaveToTayon` progress (`tayon-save:{uuid}`) and MX lookups (`mx:{domain}`, 1 day). Laravel's mail config is unused: all email goes through `RexsetMailer`. `HumanCheck::logBlocked()` writes to the `single` channel (`storage/logs/laravel.log`).

## `.env` keys

Keys present in `.env.example` (values there are placeholders; the WebImage-specific block is at the end):

| Group | Keys |
|-------|------|
| App | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE`, `APP_MAINTENANCE_DRIVER`, `BCRYPT_ROUNDS`, `#APP_INDEXABLE` |
| Logs | `LOG_CHANNEL`, `LOG_STACK`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_LEVEL` |
| Database | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Session / cache / queue | `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN`, `CACHE_STORE`, `QUEUE_CONNECTION`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK` |
| Skeleton leftovers | `MEMCACHED_HOST`, `REDIS_*`, `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `AWS_*`, `VITE_APP_NAME` |
| Tayon media | `TAYON_MEDIA_API_URL`, `TAYON_MEDIA_FAKE` |
| Limits (commented) | `WI_GUEST_MAX_FILES`, `WI_GUEST_MAX_MB`, `WI_GUEST_PER_HOUR`, `WI_GUEST_RETENTION`, `WI_USER_MAX_FILES`, `WI_USER_MAX_MB`, `WI_USER_PER_HOUR`, `WI_USER_RETENTION` |
| Email | `REXSET_EMAIL_API_URL`, `REXSET_EMAIL_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` |
| Turnstile | `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` |
| Email validation | `TAYON_EMAIL_API_URL`, `TAYON_EMAIL_API_KEY` |

Not in `.env.example` but read by config: `ASSET_VERSION`, `TAYON_MEDIA_MAX_MB`, `WI_MIN_FORM_SECONDS`, `WI_EMAIL_MX_CHECK`, `WI_QUEUE`, `DB_QUEUE_RETRY_AFTER`, `TAYON_MEDIA_FAKE_DIR`.

Setup guide: [../environments/SETUP.md](../environments/SETUP.md).
