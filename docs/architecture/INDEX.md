# Architecture

How WebImage is structured: stack, folder and class map, request lifecycle, routes, configuration, front end and outside services.

## Documents

| Document | Description |
|----------|-------------|
| [ARCHITECTURE.md](ARCHITECTURE.md) | Stack and versions (Laravel 12, Livewire 3, PHP 8.3, Imagick); component diagram; `bootstrap/app.php` middleware (`EnsureGuestToken`, `SetLocale`, `EnsureNotBlocked`, `SeoHeaders`, alias `admin`); `AppServiceProvider` bindings and rate limiters; how pages, Livewire, the queue worker and the scheduler fit together; one line per class in `app/`; `resources/views`, `public/`, `lang/` maps |
| [ROUTES.md](ROUTES.md) | All 50 routes of `routes/web.php` by area (marketing ×21, crawler files, converter and files, promo, auth, Tayon launch, admin) with method, URI, name, handler, middleware and who can access; vendor routes; `webimage:make-admin`, `webimage:prune` and the schedule |
| [CONFIG.md](CONFIG.md) | Every key of `config/webimage.php` with env var and default; WebImage keys in `config/services.php` (tayon, turnstile, tayon_email, rexset); `app.indexable`; `app.asset_version` and when to bump it; session, queue, cache and mail drivers; `.env` / `.env.example` keys |
| [FRONTEND.md](FRONTEND.md) | Layouts `app` / `auth` and partials (head, navbar, topbar, scripts, theme-script); Tayon Bootstrap 4 assets; `webimage.css` sections and `--wi-*` tokens; dark default and `wlToggleTheme`; mobile header (≤767px) and drawer (≤899px); `webimage.js` modules (`wiConverter`, `wiEditor`, `wiOverlaySvg`, `transformImage`); `wiLoadTurnstile`, `wiTurnstile`, `wiToast`, Livewire hooks; icon rule |
| [EXTERNAL-SERVICES.md](EXTERNAL-SERVICES.md) | Rexset email API, Cloudflare Turnstile, contact-api email validation, Tayon media API, Cloudflare CDN, Google Fonts: purpose, config keys, code entry point, endpoints, failure behaviour |

## Quick Reference

- No JS build: edit `public/css/webimage.css` / `public/js/webimage.js` directly, then bump `asset_version` in `config/app.php` (Cloudflare caches `?v=`).
- Queue worker: supervisor `webimage-queue`, `queue:work database --queue=previews,images,default`; after code changes run `php artisan queue:restart`.
- Scheduler: `webimage:prune` every 10 min, `queue:prune-failed --hours=168` daily.
- List routes read-only: `runuser -u nginx -- php artisan route:list --except-vendor -v` (artisan as `nginx`, not root).
- Admin routes return 404 (not 403) to non-admins; other people's batches and files also return 404.
