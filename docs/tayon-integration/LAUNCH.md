# The Tayon launch (Apps → Image Converter)

app.tayon.ai has an **Apps → Image Converter** item that opens WebImage in a new tab, already signed in with the Tayon email and connected with an automatic Integration Key. No password and no pasted key. This page is how WebImage implements it.

---

## Flow

```
Tayon  GET /free-tools/webimage/open  →  302 https://webimage.tayon.app/tayon/connect?code=<64>
WebImage  POST {TAYON_APP_URL}/api/v1/free-tools/exchange  (Bearer TAYON_LAUNCH_SECRET, {code})
       ←  {tayon_account_uid, email, first_name, last_name, locale, integration_key, …}
WebImage  find / create / confirm the user → sign in → save + activate the key → claim guest batches → home
```

The key never travels through the browser. The code is single use, lasts 120 s and is consumed even by a failed exchange, so there is **no retry**.

## Files

| File | Role |
|------|------|
| `app/Services/Tayon/TayonLaunch.php` | interface, bound in `AppServiceProvider` to `TayonLaunchClient` |
| `app/Services/Tayon/TayonLaunchClient.php` | the exchange: 10 s timeout, no retry; maps 401/403 → `unauthorized`, 404 → `expired`, 429 → `rate_limit`, anything else (5xx, connection error, bad envelope) → `unavailable`. Lowercases the email, keeps `locale` only if `en`/`pt_BR`/`es`, turns an empty key into `null` |
| `app/Services/Tayon/TayonLaunchException.php` | carries `kind` |
| `app/Http/Controllers/TayonLaunchController.php` | `connect()` (`GET /tayon/connect`), `confirmEmail()` (the emailed link), `failed()` (the friendly page) |
| `app/Support/TayonLaunchLogin.php` | `refusal()`, the pending link (`storePending`, `pending`, `confirmPending`, `forgetPending`) and `finish()`, the sign-in |
| `app/Livewire/Auth/TayonLink.php` + `resources/views/livewire/auth/tayon-link.blade.php` | `/tayon/link`, the confirm-once page |
| `app/Http/Middleware/PrivateNoReferrer.php` | `Cache-Control: no-store, private` and `Referrer-Policy: no-referrer` on the three routes |
| `resources/views/tayon/failed.blade.php`, `tayon/partials/failed.blade.php` | the friendly page with "Back to Tayon" (`TAYON_APP_URL`); it never redirects on its own |
| `resources/views/emails/tayon-link.blade.php` | the confirmation email (Rexset) |
| `database/migrations/2026_11_25_000100_add_tayon_launch_columns.php` | `users.tayon_account_uid` (unique), `users.created_via`, `tayon_connections.source`, `tayon_connections.tayon_account_uid` |

## Routes

| Method | URI | Name | Middleware |
|--------|-----|------|------------|
| GET | `/tayon/connect?code=` | `tayon.connect` | `PrivateNoReferrer`, `throttle:30,1` |
| GET | `/tayon/link` | `tayon.link` | `PrivateNoReferrer` |
| GET | `/tayon/link/confirm/{user}/{nonce}` | `tayon.link.confirm` | `PrivateNoReferrer`, `throttle:30,1`; signature checked in the controller (`hasValidSignature()`) so a bad link gets the friendly page, not a 403 |

They sit outside the `guest` group (a signed-in user can launch too) and have **no** Turnstile, honeypot or timing check, by design.

## `connect()` step by step

1. `code` must match `[A-Za-z0-9_-]{64}`; otherwise the "expired" page, and Tayon is not called.
2. Reads `Visitor::guestToken()` (the `wi_guest` cookie survives a session invalidate), then exchanges the code. A failure shows the friendly page by kind; `unauthorized` is logged at **error** level (a config bug: check `TAYON_LAUNCH_SECRET`), the others at warning.
3. Signed in as someone else: `Auth::logout()`, session invalidate and token regenerate. "Same person" = same `tayon_account_uid`, or, for an unlinked account, the same email.
4. Finds the user:
   1. by `users.tayon_account_uid` → sign in;
   2. a user with `lower(email)` that is linked to a **different** uid → friendly page "already linked to a different Tayon account";
   3. an unlinked user with that email:
      - already signed in as that user → linked at once (the session proves it);
      - otherwise → confirm once (below);
   4. no user → **create**: name from first + last name (or the email's local part), random `Str::password(40)`, `locale` from Tayon, `created_via = tayon`, `tayon_account_uid`.
5. `TayonLaunchLogin::refusal()`: a **blocked** user gets the login form's blocked message; an **admin** gets "Admin accounts cannot be opened from Tayon. Sign in with your password instead." (an admin or blocked user is never logged in by the launch).
6. `TayonLaunchLogin::finish()`.

## `finish()`: the sign-in

- `Auth::login($user, true)` (remember me), session regenerate, `last_login_at`/`last_login_ip`.
- If `integration_key` is not null: upsert the user's **one** `tayon_connections` row with `source = tayon_launch` (label "Tayon (automatic)", token encrypted, `tayon_account_uid`, `last_used_at = now()`), then `TayonSession::useConnection($id)` and `TayonSession::verified($key)`. That makes it the key the media client and `TayonPanel` use, and `TayonSession::connected()` is true on the very first page without a `me()` call: no hourly limit, no human check. A guest's pasted session key is replaced.
- If the key is `null` (a member without API access, or the key switched off in Tayon): nothing about connections changes; manual connections are never deleted.
- `GuestClaim::claim($user, $guest)`: batches converted as a guest move to the account ([../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md)).
- Locale: Tayon's `locale` for a just-created user; a linked user keeps their own.
- Logs `Tayon launch` with `tayon_account_uid`, `user_id`, `outcome` (`created` / `login` / `linked`) and `connected`. The code, key and secret are never logged.
- Flash toast "Connected to Tayon as :email." and redirect to `Seo::url('home')`.

## Confirm once (`/tayon/link`)

A Tayon login never takes over an existing password account by itself: the user confirms the link once.

- Session key `tayon_pending_link`: `user_id`, the exchange data, the key encrypted with `Crypt::encryptString`, the guest token, a 40-character `nonce` and `expires_at` (30 minutes). A new `/tayon/connect` drops any older pending link.
- The page: "A WebImage account already exists for :email. Confirm it's you to link it to Tayon."
  - **Password** (`confirmPassword`): the login form's limiter (`login:{ip}|{email}`, 6 failures, 300 s each); a wrong password: "This password is not correct."
  - **"Email me a confirmation link"** (`emailLink`): `URL::temporarySignedRoute('tayon.link.confirm', 30 min, [user, nonce])` sent through `RexsetMailer`; limit `tayon-link-mail:{ip}`, 3 per 10 minutes. The link works only in the browser session that holds the pending nonce; elsewhere it shows "…opened in another browser…".
  - **Cancel**: forgets the pending link; both accounts stay as they were.
- `confirmPending()` re-checks the account (still unlinked, not blocked/admin, uid not taken), sets `tayon_account_uid`, then `finish()` with outcome `linked`. Later launches match by uid.

## Account page

A `source = tayon_launch` connection shows as "Tayon (automatic)" with an "Automatic" badge. Removing it is allowed; the next launch recreates it.

## Config and env

| Key | Env | Value |
|-----|-----|-------|
| `services.tayon_launch.app_url` | `TAYON_APP_URL` | `https://app.tayon.ai` (default) |
| `services.tayon_launch.secret` | `TAYON_LAUNCH_SECRET` | shared with Tayon; only the hosted site has one; never committed |

Without a secret every launch shows the friendly page (logged as an error).

## Troubleshooting

| Symptom | Cause |
|---------|-------|
| Every launch: "We could not connect to Tayon right now", `laravel.log` has "the exchange secret was refused" | `TAYON_LAUNCH_SECRET` differs from the one Tayon has, or `config:cache` is stale |
| "This link has expired" | the code was older than 120 s, already used (a reload of `/tayon/connect`), or a malformed URL |
| Signed in but not connected | Tayon sent `integration_key = null` (member without API access, or the automatic key switched off on Tayon's Integration Keys screen) |
| "Admin accounts cannot be opened from Tayon" | by design; admins sign in with their password |

## Tests

`tests/Feature/TayonLaunchTest.php` (19) runs the real `TayonLaunchClient` against `Http::fake()` on `https://tayon.example.test` ([../testing/TESTING.md](../testing/TESTING.md)).
