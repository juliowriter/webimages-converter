# Setup

What WebImage needs on a server and what every `.env` key does.

---

## Requirements
| Need | Why |
|---|---|
| PHP 8.3 (composer allows ^8.2) with `imagick`, `mbstring`, `pdo_mysql`, `zip`, `fileinfo` | Laravel 12 + the Imagick pipeline + ZIP downloads |
| ImageMagick with WebP delegate | `Imagick::queryFormats('WEBP')` must not be empty |
| MariaDB 10.6+ | app data, cache table unused (file cache), database queue |
| Composer 2 | PHP dependencies (no Node, no JS build step) |
| nginx + PHP-FPM | web server |
| supervisor | keeps the queue worker running |
| cron | `schedule:run` every minute |

Check the WebP delegate:
```bash
php -r 'echo implode(",", (new Imagick)->queryFormats("WEBP")), PHP_EOL;'
```

## Install
Follow the Quick start in the [README](../../README.md#quick-start). On a server, also:

```bash
chown -R nginx:nginx storage bootstrap/cache     # the user of PHP-FPM and the worker
chown root:nginx .env && chmod 640 .env
chcon -R -t httpd_sys_rw_content_t storage bootstrap/cache   # only with SELinux enforcing
```
Point the web server at `public/`, then run the worker and the scheduler ([OPERATIONS.md](OPERATIONS.md)).

## `.env` keys

| Key | Production value | Notes |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | |
| `APP_URL` | your https URL | used in emails, sitemap, canonical URLs |
| `APP_KEY` | generated | one per environment; it also encrypts sessions and saved Tayon keys |
| `APP_INDEXABLE` | unset | true when `APP_ENV=production` ([SEO.md](../seo-marketing/SEO.md)) |
| `ASSET_VERSION` | unset | overrides the default in `config/app.php`; bump the default when CSS/JS change |
| `DB_*` | your database | MariaDB, or any database Laravel supports |
| `SESSION_DRIVER` / `SESSION_ENCRYPT` | `file` / `true` | sessions may hold a Tayon key, so keep them encrypted |
| `CACHE_STORE` | `file` | rate limiters and Tayon save progress live in the cache |
| `QUEUE_CONNECTION` | `database` | |
| `TAYON_MEDIA_API_URL` | `https://app.tayon.ai` | |
| `TAYON_MEDIA_FAKE` | `false` | `true` = demo library ([CLIENT.md](../tayon-integration/CLIENT.md)) |
| `TAYON_APP_URL`, `TAYON_LAUNCH_SECRET` | unset | sign-in from Tayon, hosted site only ([LAUNCH.md](../tayon-integration/LAUNCH.md)) |
| `REXSET_EMAIL_API_URL` / `REXSET_EMAIL_API_KEY` | your key | without a key no email is sent |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | your sender | |
| `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` | your keys | empty = Turnstile off ([BOT-PROTECTION.md](../security/BOT-PROTECTION.md)) |
| `TAYON_EMAIL_API_URL` / `TAYON_EMAIL_API_KEY` | optional | empty key = local checks only |
| `WI_GUEST_*`, `WI_USER_*` | unset | override the limits ([LIMITS.md](../accounts/LIMITS.md)) |
| `WI_MIN_FORM_SECONDS`, `WI_EMAIL_MX_CHECK` | unset | bot timing and MX check; the tests set them to 0/false |

After any `.env` change: `php artisan config:cache` (or `config:clear`) and `php artisan queue:restart`.

## Local test run
`php artisan test` uses sqlite in memory and needs none of the services above ([TESTING.md](../testing/TESTING.md)).
