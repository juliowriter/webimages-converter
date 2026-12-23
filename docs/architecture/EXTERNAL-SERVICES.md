# External Services

Every outside service WebImage talks to: what it is for, its config keys, the code entry point, and what happens when it fails. Use it when a service misbehaves, a key changes, or you add a new integration.

---

## Summary

| Service | Purpose | Config keys | Entry point | When it fails or is not configured |
|---------|---------|-------------|-------------|------------------------------------|
| Rexset email API | All outgoing email (password reset) | `services.rexset.*` (`REXSET_EMAIL_API_URL`, `REXSET_EMAIL_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`) | `App\Services\RexsetMailer::send()` | No key: logs a warning, returns `false`. HTTP error or exception: logs a warning, returns `false`. The user still sees "link sent". |
| Cloudflare Turnstile | Human check on sign-up, sign-in, forgot password and a guest's first upload/convert | `services.turnstile.*` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`) | `App\Services\Security\Turnstile::verify()` | No keys: off (every check passes). Cloudflare unreachable: **fails open** (returns `true`), honeypot, timing and rate limits still apply. |
| Tayon email validation (contact-api) | Sign-up email check | `services.tayon_email.*` (`TAYON_EMAIL_API_URL`, `TAYON_EMAIL_API_KEY`) | `App\Services\Security\EmailValidator::validate()` | No key, non-2xx, unexpected body or exception: the local PHP port decides. |
| Tayon media API (app.tayon.ai) | Pick images from a Tayon media library; save WebP files back | `services.tayon.*` (`TAYON_MEDIA_API_URL`, `TAYON_MEDIA_FAKE`, `TAYON_MEDIA_MAX_MB`) | `App\Services\Tayon\TayonMediaClient` (bound to `TayonMedia`) | Throws `TayonException` with a `kind`; the panel and jobs show its translated message. |
| Cloudflare CDN | DNS, TLS, caching of static files, bot settings | none in the app | `trustProxies(at: '*')`, `?v=` asset URLs | Stale CSS/JS when `asset_version` is not bumped. |
| Google Fonts | Poppins and Roboto | none | `@import` in `public/css/theme.css` | Falls back to the system sans-serif. |

## Rexset email API

| Item | Value |
|------|-------|
| Endpoint | `REXSET_EMAIL_API_URL`; config default `https://send.rexset.com/send.php`. `RexsetMailer::endpoint()` accepts the base URL (`https://send.rexset.com`, as in `.env.example`) and appends `/send.php`. |
| Auth | header `X-API-Key: {REXSET_EMAIL_API_KEY}` |
| Request | `POST` JSON `{from, from_name, to, subject, body, is_html: true}`, timeout 15 s |
| Sender | `webimage-notifications@tayon.app` ("Tayon WebImage") |
| Callers | `App\Livewire\Auth\ForgotPassword::send()` with `resources/views/emails/reset-password.blade.php` |
| Logs | `Rexset key missing; email not sent`, `Rexset send failed` (status + first 500 chars of the body), `Rexset send error: …` |

Laravel's `Mail` facade and `config/mail.php` are not used.

## Cloudflare Turnstile

| Item | Value |
|------|-------|
| Verify endpoint | `POST https://challenges.cloudflare.com/turnstile/v0/siteverify` (form: `secret`, `response`, `remoteip`), timeout 8 s |
| Enabled | `Turnstile::enabled()`: both keys non-empty |
| Token checks | Empty token or longer than 2048 chars → refused. When an `action` is given and Cloudflare returns a different `action`, refused. |
| Actions | `login`, `register`, `forgot` (forms, via `ProtectsForm::passesBotCheck()`), `upload` (`HumanCheckController`) |
| Browser script | `https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit`, injected on demand by `wiLoadTurnstile()`; never in page HTML |
| After a pass | `HumanCheck::markHuman()` stores `wi_human_until` in the session for 180 minutes; signed-in users and connected Tayon keys always count as human |
| Logs | `turnstile: rejected` (error codes, IP), `turnstile: verify failed: …` (fail open) |
| Test keys | Site `1x00000000000000000000AA`, secret `1x0000000000000000000000000000000AA` (always pass). See [../testing/TESTING.md](../testing/TESTING.md#manual-browser-checks). |

Full flow: [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md).

## Tayon email validation (contact-api.tayon.ai)

| Item | Value |
|------|-------|
| Endpoint | `POST {TAYON_EMAIL_API_URL}/api/validate-email` with JSON `{email}`, timeout 12 s |
| Auth | `Authorization: Bearer {TAYON_EMAIL_API_KEY}` |
| Cost | 1 Tayon `email_validation` credit per call |
| Answer used | `data.result` = `valid` or `bad`; `data.reason` mapped to `typo`, `disposable`, `syntax`, `mx`, `other`; `data.suggestion` |
| Fallback | `EmailValidator::local()`: typo domains (with suggestion), disposable list `resources/data/disposable_domains.txt` (and parent domains), syntax, MX lookup (`dns_get_record`, cached 1 day under `mx:{domain}`, suspicious MX hosts refused). MX lookups are skipped when `webimage.email_mx_check` is false. |
| Caller | `App\Livewire\Auth\Register::register()` |
| Logs | `email-validate: API unavailable` (status), `email-validate: API error: …` |

Rules and messages: [../security/EMAIL-VALIDATION.md](../security/EMAIL-VALIDATION.md).

## Tayon media API (app.tayon.ai)

| Item | Value |
|------|-------|
| Base URL | `TAYON_MEDIA_API_URL` (default `https://app.tayon.ai`) |
| Auth | `Authorization: Bearer {Integration Key}`; the key comes from `TayonSession::token()` (session or encrypted `tayon_connections.token`) and never reaches the browser |
| Endpoints | `GET /api/v1/media/me`, `GET /api/v1/media/folders`, `POST /api/v1/media/folders`, `GET /api/v1/media` (`folder`, `search`, `ext=jpg,jpeg,png,webp`, `page`, `per_page`), `GET /api/v1/media/{uid}/file`, `POST /api/v1/media` (multipart upload) |
| Timeouts | 30 s default with 2 retries on connection errors; download 60 s (streamed to disk, refused above `TAYON_MEDIA_MAX_MB` = 8 MB); upload 120 s |
| Error kinds | 401 → `auth`; 403 `PERMISSION_DENIED` → `permission`, other 403 → `auth`; 429 → `rate_limit` (with `Retry-After`); 404 without a `code` → `unavailable`; 413 → `too_large`; connection error → `network`; anything else not `success: true` → `error` |
| Callers | `TayonPanel` + `UsesTayonConnection` (connect, browse), `ImportFromTayon` (download, releases itself on `rate_limit`), `SaveToTayon` (upload) |
| Fake | `TAYON_MEDIA_FAKE=true` binds `FakeTayonMedia` (any key except `invalid` works; demo files in `storage/app/fake-tayon`, served by `/fake-tayon/{file}`). |

Client details: [../tayon-integration/CLIENT.md](../tayon-integration/CLIENT.md). Problems: [../tayon-integration/TROUBLESHOOTING.md](../tayon-integration/TROUBLESHOOTING.md).

## Cloudflare CDN

| Concern | How the app handles it |
|---------|------------------------|
| Client IP | `trustProxies(at: '*')` in `bootstrap/app.php`, so `request()->ip()` (rate limits, Turnstile `remoteip`, logs) is the visitor's IP |
| Static files | Cached by full URL. Versioned files carry `?v={app.asset_version}`; bump it when CSS or JS change ([CONFIG.md](CONFIG.md#bumping-asset_version)). |
| Private files | Previews and outputs send `Cache-Control: private` (`max-age=3600` / `600`), so they are not shared through the CDN. |
| Promo images | `/promo/{40-hex name}.{ext}` sends `public, max-age=31536000, immutable`; new content gets a new hashed name. |
| AI crawlers | `public/robots.txt` allows them on public pages. Cloudflare can block AI bots for a whole zone; turn that off if you want them. |
