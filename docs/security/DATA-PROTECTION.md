# Data Protection

How WebImage protects users' images, Tayon Integration Keys and sessions: encryption, ownership checks, retention and pruning, the guest cookie, what is reachable over the web, and secret-handling rules. Read it before you store a new secret, serve a new file, or change sessions or jobs.

---

## Summary

| Asset | Protection | Where |
|---|---|---|
| Session data (incl. a guest's Tayon key) | encrypted at rest (`SESSION_ENCRYPT=true`) | `config/session.php`, `.env` |
| Saved Tayon keys | `encrypted` Eloquent cast, hidden from serialization | `App\Models\TayonConnection` |
| Tayon keys in queued jobs | `ShouldBeEncrypted` payloads | `ImportFromTayon`, `SaveToTayon` |
| Users' images | outside `public/`, served only after an ownership check | `storage/app/private/work/{batch uuid}`, `FileController` |
| Expired files | deleted every 10 minutes | `webimage:prune` in `routes/console.php` |
| `.env`, `storage/`, `docs/` | not under the web root (`public/`) | web server config |
| Secrets | env keys only; never logged, never sent to the browser | rules below |

## Sessions

- `SESSION_ENCRYPT=true` in `.env.example`; keep it on. Laravel encrypts the whole session payload with `APP_KEY` before writing it.
- Why: a guest's Tayon Integration Key is kept in the session (`TayonSession::KEY` = `tayon_token`) when it is not saved to an account. With file sessions (`SESSION_DRIVER=file`, `storage/framework/sessions/`) the key would otherwise sit in plain text on disk.
- Other session keys: `wi_human_until` (Turnstile pass), `locale`, `tayon_connection_id`, `tayon_off`, `wi_settings` (flashed), `toast` (flashed).
- Cookies: `http_only` true, `same_site` lax. The session cookie is encrypted by Laravel's `EncryptCookies`.
- Rotating `APP_KEY` invalidates every session, every saved Tayon connection and every queued Tayon job. Don't rotate it without a plan to have users reconnect Tayon.

## Tayon Integration Keys

| Where the key lives | How it is protected |
|---|---|
| Browser | Only while typed: `tokenInput` in `UsesTayonConnection` is cleared after a successful connect. The panel never renders the key; saved connections show `TayonConnection::maskedToken()` (`••••` + last 4 characters) |
| Session (guests, or accounts that untick "Save this connection") | encrypted session |
| `tayon_connections.token` | `'token' => 'encrypted'` cast (AES-256 with `APP_KEY`); `$hidden = ['token']` keeps it out of `toArray()`/JSON |
| Queue payload | `ImportFromTayon` and `SaveToTayon` implement `Illuminate\Contracts\Queue\ShouldBeEncrypted`, so the `jobs` and `failed_jobs` rows hold an encrypted payload |
| HTTP to Tayon | `Authorization: Bearer` over HTTPS only (`TayonMediaClient::http()`) |

Removing a connection on the Account page (`Account\Profile::removeConnection()`) deletes the row; deleting a user (`User::deleteWithFiles()`) cascades to `tayon_connections`. See [../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md).

## Ownership of batches and files

`App\Models\Concerns\OwnedByVisitor` (used by `Batch`):

| Method | Rule |
|---|---|
| `scopeOwnedByVisitor()` | signed in: `user_id = auth id`; guest: `user_id IS NULL AND guest_token = wi_guest cookie` |
| `isOwnedByVisitor()` | same rule; the guest comparison uses `hash_equals()` |
| `fillOwner()` | sets `user_id`, or `guest_token` for guests |

Every file route goes through `FileController::authorizeBatch()`: not the owner and not `is_admin` → **404** (not 403, so batch and image UUIDs can't be probed); purged → **410** "These files have expired and were deleted."

| Route | Controller method | Cache header |
|---|---|---|
| `GET /img/{image:uuid}/preview` | `preview()` | `private, max-age=3600` |
| `GET /img/{image:uuid}/out/{output}` | `output()` (output looked up within that image) | `private, max-age=600` |
| `GET /b/{batch:uuid}/zip` | `zip()` (temporary `webimage-{uuid8}-{random8}.zip`, one per download, deleted after send) | download |
| `GET /b/{batch:uuid}` | `MarketingController::batch()` | page, `noindex, nofollow` |
| `POST /b/{batch:uuid}/upload` | `UploadController::store()` (same rule: owner or `is_admin`, else 404) | JSON |

The Livewire converter checks the same rule in `Converter::batch()` and `mount()`; `TayonPanel::save()` checks `isOwnedByVisitor()` before queuing a save. `/fake-tayon/{file}` returns 404 unless `TAYON_MEDIA_FAKE` is on. Details of the guest model: [../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md).

## The guest cookie

- `App\Http\Middleware\EnsureGuestToken` gives every browser a `wi_guest` cookie: a random UUID v4, 2 years, `HttpOnly`, `SameSite=Lax`.
- It is excluded from cookie encryption (`bootstrap/app.php`: `encryptCookies(except: ['wi_guest'])`). It carries no data; its only value is being unguessable (122 random bits).
- `Visitor::guestToken()` accepts only a valid UUID.
- On sign-in or sign-up, `GuestClaim::claim()` moves the guest's batches to the account (`guest_token` set to null) and extends their expiry to the account retention.

## Retention and pruning

| Visitor | Retention (`expires_at`) | Config / env |
|---|---|---|
| Guest | 60 minutes | `webimage.limits.guest.retention_minutes` / `WI_GUEST_RETENTION` |
| Account | 1440 minutes (24 h) | `webimage.limits.user.retention_minutes` / `WI_USER_RETENTION` |

`Batch::touchExpiry()` resets `expires_at` on each upload, Tayon import and conversion.

`php artisan webimage:prune` (scheduled every 10 minutes, `withoutOverlapping()`):
0. Marks images `queued`/`processing` for more than 6 h (in batches busy for more than 6 h) `failed` and refreshes the batch totals, so stuck batches expire too.
1. For each batch with `expires_at < now`, not purged and not `queued`/`processing`: deletes `storage/app/private/work/{uuid}`, nulls `images.path_original` and `outputs.path`, sets `purged_at`. Rows stay for history and admin statistics.
2. Deletes batches with `file_count = 0` older than one day, through Eloquent (their folders go too).
3. Deletes folders under `storage/app/private/work/` that have no live batch and are older than one hour.

`queue:prune-failed --hours=168` runs daily, so failed job payloads (encrypted) are kept for 7 days. Image metadata kept after purge: original name, sizes, dimensions, settings, IP of the batch creator.

## What the web can reach

- **The web root must be `public/`.** `docs/`, `storage/`, `.env` and `app/` are outside it. Also deny dotfiles, e.g. in nginx: `location ~ /\.(?!well-known) { deny all; }`.
- Users' images live in `storage/app/private/`, never in `public/` or `storage/app/public`. They are served only by `FileController` after the checks above.
- Promo images (`storage/app/private/promos/`) are served by `/promo/{file}` only for 40-hex-character names.

## `.env`

- Recommended: owner `root`, group of the web server user, mode `640`, so PHP-FPM and the queue worker can read it and nobody else can. If the web server cannot read it, every request fails with "No application encryption key".
- Ignored by git (`.gitignore`).

## Rules for secrets

- Read secrets only through `config()`, from env keys: `APP_KEY`, `TURNSTILE_SECRET_KEY`, `TAYON_EMAIL_API_KEY`, `REXSET_EMAIL_API_KEY`, `DB_PASSWORD`. The Tayon keys are user data, never config.
- **Never log a secret or a Tayon key.** Current log lines carry only status codes, error codes, IPs, user agents, image UUIDs and exception messages (`turnstile:`, `bot-check:`, `email-validate:`, `Rexset send failed`, `webimage: processing failed`). Keep new log lines to that level.
- Never pass a key to the browser: no public Livewire property may hold one after the request that needs it (`UsesTayonConnection` clears `tokenInput`; `TayonPanel` stores only `accountName` and `canUpload`).
- A job that carries a key must implement `ShouldBeEncrypted`.
- Don't put keys or passwords in docs or commits.
