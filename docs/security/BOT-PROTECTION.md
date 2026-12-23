# Bot Protection

How WebImage keeps scripts and spam bots away from sign-up, sign-in, password reset, uploads and conversions: Cloudflare Turnstile, a honeypot, a minimum fill time, a "passed once" session flag and user-agent heuristics. Read it before you touch the auth forms, the converter's upload path, `HumanCheck` or the Turnstile scripts.

---

## Principles

- **Only actions are protected, never page views.** Nothing in this document runs on a plain GET of a public page, so Googlebot, Bingbot and AI crawlers (GPTBot, ClaudeBot, PerplexityBot…) read every page unchallenged. The Turnstile script is not in any page's HTML: `wiLoadTurnstile()` injects it only when a protected action starts.
- **One pass per browser session.** A browser that passed Turnstile once (on a form or in the converter) is not asked again for 3 hours (`HumanCheck::TTL_MINUTES`), within the session.
- **Signed-in users and connected Tayon customers count as human.** They passed Turnstile at sign-in/sign-up, or they hold a Tayon Integration Key that Tayon accepted (re-checked at most every 10 minutes; a revoked key stops counting, see [../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md)).
- **Fail open on Cloudflare outages.** If Cloudflare can't be reached, verification passes and the heuristics and rate limits still apply.
- **Off without keys.** Empty `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` disable Turnstile everywhere; the honeypot, timing and user-agent checks keep running.

## What protects what

| Action | Entry point | Checks |
|---|---|---|
| Sign up | `App\Livewire\Auth\Register::register()` | validation → `passesBotCheck('register')` (honeypot, min time, Turnstile) → email check ([EMAIL-VALIDATION.md](EMAIL-VALIDATION.md)) → rate limit 5/h per IP |
| Sign in | `App\Livewire\Auth\Login::authenticate()` | validation → `passesBotCheck('login')` → rate limit 6 failures / 5 min per IP + email |
| Forgot password | `App\Livewire\Auth\ForgotPassword::send()` | validation → `passesBotCheck('forgot')` → rate limit 5/h per IP |
| Converter human gate | `POST /human-check` → `HumanCheckController::store()` | `looksScripted()` → Turnstile (action `upload`) → `markHuman()`; route throttle `20,1` |
| Create a batch | `Converter::ensureBatch()` | `abort_if(HumanCheck::required(), 403)` |
| Upload a file | `POST /b/{uuid}/upload` → `UploadController::store()` | owner check → `looksScripted()` → `HumanCheck::required()` → limits; route throttle `uploads` |
| Convert | `Converter::convert()` | `HumanCheck::required()` → dispatches `wi-human-needed` instead of converting |

The `uploads` rate limiter is defined in `app/Providers/AppServiceProvider.php`: 120 requests per minute per user id (or IP for guests) and 1000 per hour per IP. The hourly image allowance is separate ([../accounts/LIMITS.md](../accounts/LIMITS.md)).

## Turnstile verification: `app/Services/Security/Turnstile.php`

| Method | Behaviour |
|---|---|
| `static enabled(): bool` | true only when both `services.turnstile.site_key` and `services.turnstile.secret_key` are set |
| `static siteKey(): ?string` | the public site key, rendered into the widget |
| `verify(?string $token, ?string $ip, ?string $action): bool` | see below |

`verify()`:
1. Returns `true` when Turnstile is disabled.
2. Returns `false` for an empty token or one longer than 2048 characters.
3. POSTs (form-encoded, 8 s timeout) `secret`, `response` and `remoteip` to `https://challenges.cloudflare.com/turnstile/v0/siteverify`.
4. **Action check:** when `success` is true, an `$action` was given and Cloudflare returns an `action` that differs, the result is `false`. A token made for `login` can't be replayed on `register` or on the converter gate (`upload`).
5. A rejection is logged as `turnstile: rejected` with Cloudflare's `error-codes` and the IP.
6. Any exception (timeout, DNS, Cloudflare down) logs `turnstile: verify failed: …` as a warning and returns `true` (fail open).

Config keys live in `config/services.php` under `turnstile` (env `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`). Cloudflare's always-pass test keys can be used on a local machine; a real widget must list your hostname.

## The session flag: `app/Support/HumanCheck.php`

| Member | Value / behaviour |
|---|---|
| `SESSION_KEY` | `wi_human_until` (a Unix timestamp in the session) |
| `TTL_MINUTES` | `180` |
| `SCRIPT_UA` | regex of library and headless user agents (below) |
| `markHuman()` | stores now + 180 min under `wi_human_until` |
| `required()` | `Turnstile::enabled() && ! isHuman()`: whether a guest must still pass the check |
| `isHuman()` | true when `auth()->check()`, or `TayonSession::connected()`, or `wi_human_until` is in the future |
| `looksScripted(Request)` | true when the user agent is empty, shorter than 20 characters, or matches `SCRIPT_UA`, or when the request has no `Accept-Language` header |
| `logBlocked($action, $reason)` | writes `bot-check: blocked` with action, reason, IP and the first 160 characters of the UA to the `single` log channel (`storage/logs/laravel.log`) |

`SCRIPT_UA` matches (case-insensitive): `curl`, `wget`, `python-requests`, `python-urllib`, `aiohttp`, `httpx`, `go-http-client`, `java/`, `okhttp`, `libwww-perl`, `php/`, `guzzlehttp`, `node-fetch`, `axios`, `postmanruntime`, `insomnia`, `scrapy`, `headlesschrome`, `phantomjs`.

`looksScripted()` is called only by `UploadController::store()` and `HumanCheckController::store()`. Real browsers always send `Accept-Language`; search crawlers never upload, so this never affects SEO.

The session itself expires after `SESSION_LIFETIME` (120 minutes of inactivity), so in practice the pass lasts for the browser session, capped at 3 hours.

| `reason` in the log | Source |
|---|---|
| `honeypot` | `ProtectsForm`: the hidden `website` field was filled |
| `too_fast` | `ProtectsForm`: submitted sooner than `webimage.min_form_seconds` after render |
| `scripted` | `UploadController` (action `upload`) or `HumanCheckController` (action `human-check`) |

## Livewire forms: `ProtectsForm` + `<x-bot-protection>`

`app/Livewire/Concerns/ProtectsForm.php` is used by `Login`, `Register` and `ForgotPassword`. Each form's Blade view puts `<x-bot-protection action="login|register|forgot" />` inside the `<form>`.

Properties:

| Property | Purpose |
|---|---|
| `string $turnstileToken` | filled by the widget's callback (`$wire.set('turnstileToken', t, false)`, no extra request) |
| `string $website` | honeypot, bound to the hidden input |
| `#[Locked] int $renderedAt` | set to `time()` in `mountProtectsForm()`; locked so the browser can't change it |

`passesBotCheck(string $action, string $errorField = 'email'): bool`, called first thing in each submit method (after `validate()`):
1. **Honeypot / too fast:** if `website` is not empty, or fewer than `config('webimage.min_form_seconds', 2)` seconds (env `WI_MIN_FORM_SECONDS`) passed since render → `logBlocked()`, error "Please try again." on `$errorField`, return false.
2. **Already human:** `HumanCheck::isHuman()` → return true without calling Cloudflare. A pass on the converter gate covers the forms too.
3. **Turnstile:** `verify($turnstileToken, ip, $action)`. On failure: clear the token, dispatch `turnstile-reset` (the widget resets for a new attempt), error "Please confirm you are human and try again.", return false.
4. **Success:** clear the token and call `markHuman()`. The widget is **not** reset: the next render no longer shows it (`HumanCheck::required()` is false), and a reset would make Cloudflare run the challenge again.

A failed password after a successful check therefore shows only the password error; the check is not repeated (`BotProtectionTest::test_turnstile_runs_once_per_session_and_the_widget_then_disappears`).

`resources/views/components/bot-protection.blade.php` renders:
- a `.wi-hp` wrapper (moved off-screen in `public/css/webimage.css`, `aria-hidden`) holding `<input name="website" tabindex="-1" autocomplete="off" wire:model="website">`;
- **only while `HumanCheck::required()`**, a `wire:ignore` `.wi-turnstile` div with `x-data="wiTurnstile(siteKey, action, onToken)"`, listening for `turnstile-reset.window`, with a `.wi-turnstile-box` for the widget and a hidden `.wi-turnstile-wait` status line.

## Browser side: `resources/views/layouts/partials/scripts.blade.php`

Both layouts (`layouts/app.blade.php` and `layouts/auth.blade.php`) include this partial.

### `window.wiLoadTurnstile()`
Returns one shared Promise (`window.__wiTs`). On first call it appends `https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__wiTsReady` to `<head>`; the promise resolves on Cloudflare's `onload` and rejects on a script error. If `window.turnstile` already exists it resolves at once.

### `window.wiTurnstile(siteKey, action, onToken)` (Alpine component)
Defined globally because Livewire does not run inline scripts that arrive in a re-render.

- `init()` finds the box, the note and the enclosing `<form>`, registers a **capture-phase** `submit` listener on `window`, then loads Turnstile and renders the widget with `sitekey`, `action` and a theme matching `body.wl-dark`.
- **Held submit:** when the form is submitted before a token exists, the listener calls `preventDefault()` + `stopImmediatePropagation()` (so Livewire never sends a token-less request), sets `pending`, and shows "Checking that you are human… your request will be sent automatically." When the token arrives, `callback` stores it, calls `onToken`, and re-submits the form with `requestSubmit()` (or a synthetic `submit` event).
- `expired-callback` clears the token. `error-callback` clears it, sets `failed`, and, if a submit is held, shows "The human check could not load. Reload the page, or try another browser or network." in red. A failed script load also sets `failed`, so the next submit shows that message.
- `reset()` clears the token and calls `turnstile.reset(id)`; triggered by the server's `turnstile-reset` event.
- `destroy()` removes the submit listener.

### Converter gate: `humanGate()` in `public/js/webimage.js`
`window.wiConverter(opts)` receives `needsHuman` (`HumanCheck::required()`, from `Converter::render()`) and `siteKey` (null when Turnstile is off).

- `addFiles()` awaits `humanGate()` before anything else when `needsHuman` is true.
- `humanGate()` opens the modal (`humanOpen`, in `livewire/converter.blade.php`: "Confirm you are human to start converting…"), loads Turnstile, renders it in `x-ref="human"` with action `upload`, and on a token POSTs `{token}` as JSON to `/human-check` with the CSRF header.
  - `200 {ok:true}` → `needsHuman = false`, modal closes, the promise resolves and the uploads start.
  - `403` (scripted) → shows the failure text and stops (no loop).
  - other errors → shows the server error and calls `turnstile.reset(box)` for another try.
  - widget `error-callback` or script load failure → shows `opts.texts.humanLoad`.
- `humanGate()` keeps the promise's `reject` in `humanReject`. `cancelHuman()` closes the modal, drops the queued uploads and rejects that promise, so nothing waits on a closed modal; every caller ends with `.catch()`.
- An upload that returns `403` with `human: false` (the pass expired mid-batch) sets `needsHuman`, runs the gate again and re-queues that file.
- `Converter::convert()` dispatches `wi-human-needed` when the pass expired; the listener in `init()` runs the gate and then calls `$wire.convert()` again.

`HumanCheckController::store()` responses:

| Case | Status | Body |
|---|---|---|
| `looksScripted()` | 403 | `{ok:false}` (logged `human-check` / `scripted`) |
| Turnstile refused | 422 | `{ok:false, error:"Please confirm you are human and try again."}` |
| Passed | 200 | `{ok:true}`, after `markHuman()` |

## Upload endpoint checks: `UploadController::store()`

In order (one file per request; see [../converter/FILES.md](../converter/FILES.md)):

| # | Check | Response |
|---|---|---|
| 1 | `$batch->isOwnedByVisitor()` or `is_admin` | 404 |
| 2 | `HumanCheck::looksScripted()` | 403 "Your browser could not be verified. Please reload the page." (logged) |
| 3 | `HumanCheck::required()` | 403 `{ok:false, error, human:false}` |
| 4 | batch purged | 410 |
| 5 | batch busy (`queued`/`processing`) | 409 |
| 6 | batch already has `Limits::maxFiles()` images | 422 |
| 7 | missing/invalid file, or larger than `Limits::maxBytes()` | 422 |
| 8 | `ImageProcessor::probe()` (header only) fails | 422 with the file name |

## Livewire error safety net

Also in `scripts.blade.php`, inside `livewire:init`:
- `Livewire.on('toast', …)` shows SweetAlert2 toasts through `wiToast(icon, text)`.
- A `commit` hook runs after every successful Livewire commit that called a real action (a method not starting with `$` and not `_finishUpload`). It reads `memo.errors` from the returned snapshot; for each message it looks for a visible element containing that text. The first one found is scrolled into view if it is off screen; a message the page does not display anywhere is shown as a 7-second error toast. This is what keeps "Please confirm you are human and try again." or a rate-limit message from being invisible.
- A `request` hook shows "Connection problem. Check your internet connection and try again." when a Livewire request fails with no content (network failure).
- A flashed `session('toast')` is shown on `DOMContentLoaded`.

## Why SEO is unaffected

- No page view calls `Turnstile::verify()`, `looksScripted()` or `required()` as a gate; they run only in POST handlers and Livewire actions.
- The Turnstile `<script>` is never in the HTML; the converter modal and the form widget load it on demand. On the auth pages the widget markup is present, but the script is still loaded by JS only.
- `BotProtectionTest::test_public_pages_never_load_turnstile` asserts that `/`, `/pt-br`, `/jpg-to-webp` and `/how-it-works` contain no `challenges.cloudflare.com` script tag and no `X-Robots-Tag`.
- Cloudflare "Bot Fight Mode" and "Under Attack" must stay off for this host: they would challenge crawlers. See [../seo-marketing/SEO.md](../seo-marketing/SEO.md).

## Tests

`tests/Feature/BotProtectionTest.php` covers: honeypot, too-fast submit, Turnstile fail/pass on register and login, the once-per-session flow, the converter pass covering the forms, scripted uploads refused, a guest needing the gate before uploading, a connected Tayon key counting as human, and public pages never loading Turnstile. Run:

```bash
php artisan test --filter=BotProtectionTest
```

## Checking blocks in production

```bash
grep 'bot-check: blocked' storage/logs/laravel.log | tail
grep 'turnstile: rejected' storage/logs/laravel-*.log | tail
```

`bot-check` lines always go to the `single` channel (`laravel.log`). `turnstile:` lines go to the default `stack` channel, whose channels come from `LOG_STACK`; with `LOG_STACK=daily` they land in `laravel-YYYY-MM-DD.log`.
