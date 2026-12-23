# Accounts and Authentication

Sign in, sign up, password reset, sign out, the Account page, the `is_admin` and `blocked` flags with their middleware, the reset email and the `webimage:make-admin` command. Read this before changing anything about users or sessions.

---

## Routes

| Method | URL | Name | Handler | Middleware |
|--------|-----|------|---------|------------|
| GET | `/login` | `login` | `App\Livewire\Auth\Login` | `guest` |
| GET | `/register` | `register` | `App\Livewire\Auth\Register` | `guest` |
| GET | `/forgot-password` | `password.request` | `App\Livewire\Auth\ForgotPassword` | `guest` |
| GET | `/reset-password/{token}` | `password.reset` | `App\Livewire\Auth\ResetPassword` | `guest` |
| POST | `/logout` | `logout` | closure in `routes/web.php` | `auth` |
| GET | `/account` | `account` | `App\Livewire\Account\Profile` | `auth` |
| GET | `/tayon/connect`, `/tayon/link`, `/tayon/link/confirm/{user}/{nonce}` | `tayon.connect`, `tayon.link`, `tayon.link.confirm` | `TayonLaunchController`, `App\Livewire\Auth\TayonLink` | `PrivateNoReferrer`, throttle; signed in or not |

The four auth components use the layout `layouts.auth`; the Account page uses `layouts.app`. Signed-in users hitting a `guest` route are redirected to `Seo::url('home')`; guests hitting an `auth` route go to `login` (`bootstrap/app.php`). Login, register and forgot-password are `noindex, follow` ([../seo-marketing/SEO.md](../seo-marketing/SEO.md)).

## Users table flags

| Column | Values | Meaning |
|--------|--------|---------|
| `is_admin` | boolean, default false | Access to `/admin/*` and every batch/file (ownership checks pass) |
| `status` | `active` (default) or `blocked` | `User::isBlocked()` is `status === 'blocked'` |
| `locale` | `en`, `pt_BR`, `es` or null | Applied to the session at sign-in |
| `last_login_at`, `last_login_ip` | | Set at sign-in and sign-up |

`is_admin` and `status` are not mass assignable (`User::$fillable` is `name, email, password, locale, preferences`); set them with `forceFill()` or `update()` on known keys. Full schema: [../database/SCHEMA.md](../database/SCHEMA.md).

## Login (`app/Livewire/Auth/Login.php`)

Properties: `email`, `password`, `remember` (default `true`). Method `authenticate()`:

1. Validates `email` (required, email) and `password` (required).
2. `passesBotCheck('login')` (honeypot, minimum fill time, Turnstile once per session). See [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md).
3. Rate limit key `login:{ip}|{lowercased email}`: 6 failed attempts, then "Too many attempts. Try again in :s seconds." Each failure counts for 300 s; success clears it.
4. Reads the guest token (`Visitor::guestToken()`) before signing in.
5. `Auth::attempt()` with the trimmed lowercased email. Failure: "These credentials do not match our records."
6. A blocked user is logged out at once: "This account has been blocked. Contact support if you think this is a mistake."
7. Regenerates the session, stores `last_login_at`/`last_login_ip`, puts `user->locale` in the session.
8. `GuestClaim::claim($user, $guest)` moves this browser's batches into the account ([GUEST-OWNERSHIP.md](GUEST-OWNERSHIP.md)).
9. `redirectIntended(Seo::url('home'))`.

The view shows `session('success')` (after a password reset) and `session('error')` (after being blocked), a "Remember me" checkbox and a "Forgot password?" link.

## Register (`app/Livewire/Auth/Register.php`)

Properties: `name`, `email`, `password`. Method `register()`:

1. Lowercases and trims the email; validates `name` required max 120, `email` required email max 190 unique, `password` min 8.
2. `passesBotCheck('register')`.
3. `EmailValidator::validate($email)`; `EmailValidator::message()` turns an invalid result into the error by reason: `disposable` ("Temporary or disposable email addresses are not accepted…"), `typo` ("This email address looks mistyped."), otherwise "This email address does not seem to be able to receive email…", plus "Did you mean :email?" when there is a suggestion. See [../security/EMAIL-VALIDATION.md](../security/EMAIL-VALIDATION.md).
4. Rate limit key `register:{ip}`: 5 per hour.
5. Creates the user with `locale = app()->getLocale()`, `Auth::login($user, true)` (remember), regenerates the session, stores the login time and IP.
6. `GuestClaim::claim()`; flashes a toast: "Welcome! Your :n batch(es) of images are now saved in your account." or "Welcome! Your account is ready."
7. Redirects to `Seo::url('home')`.

## Sign-in from Tayon (`/tayon/connect`)

Tayon's **Apps → Image Converter** signs the user in without a password: the launch code is exchanged server to server, then the user is found by `users.tayon_account_uid`, or created (`created_via = tayon`, random password; "forgot password" sets a real one). An unlinked account with the same email must confirm once on `/tayon/link` (its password, with the login limiter, or an emailed link that only works in the same browser session). Blocked users and admins are never signed in by the launch. Like the login form it regenerates the session, stores the login time/IP and runs `GuestClaim::claim()`; it also saves and activates the automatic Tayon connection. Full details: [../tayon-integration/LAUNCH.md](../tayon-integration/LAUNCH.md).

## Forgot and reset password

`ForgotPassword::send(RexsetMailer $mailer)`:

1. Validates the email, `passesBotCheck('forgot')`.
2. Rate limit key `forgot:{ip}`: 5 per hour.
3. If an active (not blocked) user has that email: `Password::broker()->createToken($user)`, link `route('password.reset', ['token' => …, 'email' => …])`, and sends the email.
4. Always sets `sent = true` (same answer whether the account exists or not).

The email is `resources/views/emails/reset-password.blade.php` (HTML, translated strings, "tayon · WebImage" badge, "Reset password" button, "The link expires in 60 minutes"). Subject: "Reset your WebImage password". Tokens live in `password_reset_tokens` and expire after 60 minutes (`config/auth.php`, broker `users`).

`ResetPassword`: `token` (locked) from the URL, `email` from `?email=`. `save()` validates email and a password of at least 8 characters, calls `Password::broker()->reset()`, which sets the new password and clears the remember token. Failure: "This reset link is invalid or has expired." Success: flash `success` "Password changed. You can sign in now." and redirect to `login`. This form has no bot protection.

### Email delivery

All email goes through `App\Services\RexsetMailer::send($to, $subject, $html)`: HTTP POST to the Rexset API (15 s timeout, `X-API-Key` header) with `from`, `from_name`, `to`, `subject`, `body`, `is_html`. Config `services.rexset`:

| Key | Env |
|-----|-----|
| `url` | `REXSET_EMAIL_API_URL` (base URL or full `send.php`; `RexsetMailer::endpoint()` appends `/send.php` when needed) |
| `key` | `REXSET_EMAIL_API_KEY` |
| `from` | `MAIL_FROM_ADDRESS` (default `webimage-notifications@tayon.app`) |
| `from_name` | `MAIL_FROM_NAME` (default `Tayon WebImage`) |

Without a key it logs "Rexset key missing; email not sent" and returns false. Failures are logged as warnings, never thrown. See [../architecture/EXTERNAL-SERVICES.md](../architecture/EXTERNAL-SERVICES.md).

## Logout

`POST /logout` (form in the topbar account dropdown, `layouts/partials/topbar.blade.php`): `Auth::logout()`, invalidate the session, regenerate the CSRF token, redirect to `home`. The guest cookie `wi_guest` stays, but batches claimed by the account no longer belong to it.

## Account page

`App\Livewire\Account\Profile`, view `resources/views/livewire/account/profile.blade.php`, title "Account", subtitle "Member since {date}".

| Card | Action | Behaviour |
|------|--------|-----------|
| Profile | `saveProfile()` | Validates `name` (max 120), `email` (lowercased, unique except self, max 190), `locale` (in `SetLocale::LOCALES`). A changed email needs the current password in `emailPassword` (the field "Current password, to confirm the new email" appears when the typed email differs), else "Enter your current password to change your email."; the new address then runs `EmailValidator` like sign-up, with the same `EmailValidator::message()` error ([../security/EMAIL-VALIDATION.md](../security/EMAIL-VALIDATION.md)). Updates the user, clears `emailPassword`, puts the locale in the session, flashes the toast "Saved" to the session (shown after the redirect), redirects to `account` |
| Change password | `changePassword()` | `currentPassword` must match (`Hash::check`), else "The current password is not correct."; `newPassword` min 8. Clears both fields, toast "Password changed" |
| Tayon connections | `removeConnection(int $id)` | Saved Integration Keys (label, masked token `••••1234`, "Last used"). Deletes one of the user's connections; if it was the session's active connection, forgets `TayonSession::CONNECTION`. Toast "Connection removed". Connections are added from the converter's Tayon modal ([../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md)) |
| My presets | `deletePreset(int $id)` | Removes a user preset, toast "Preset deleted" ([../converter/PRESETS.md](../converter/PRESETS.md)) |
| Delete account | `deleteAccount()` | Hidden form opened by "Delete my account". `deletePassword` must match. Logs out, deletes the user with `User::deleteWithFiles()`, invalidates the session, redirects home |

`User::deleteWithFiles()` deletes the user's batches through Eloquent, so `Batch::deleting` removes their folders at once, then deletes the user; the database cascade removes images, outputs, presets and Tayon connections, and `admin_actions.admin_id` is set to null ([../database/MODELS.md](../database/MODELS.md)).

## Middleware

Registered in `bootstrap/app.php`. The `web` group appends `EnsureGuestToken`, `SetLocale`, `EnsureNotBlocked`, `SeoHeaders`; `admin` is an alias of `AdminOnly`.

| Middleware | File | Behaviour |
|------------|------|-----------|
| `EnsureNotBlocked` | `app/Http/Middleware/EnsureNotBlocked.php` | On every web request, a blocked signed-in user is logged out, the session invalidated, and redirected to `login` with the error "This account has been blocked…" |
| `AdminOnly` (`admin`) | `app/Http/Middleware/AdminOnly.php` | `abort_unless($request->user()?->is_admin, 404)`: non-admins see a 404, not a 403. Used with `auth` on the `/admin` group |

Blocking from the admin also clears `remember_token`, so a remember-me cookie cannot sign the user back in ([../admin/ABOUT.md](../admin/ABOUT.md)).

## Admins

Admins pass every ownership check (`Converter`, `MarketingController::batch`, `FileController`), see the admin menu, and reach `/admin`. Create or promote one:

```bash
php artisan webimage:make-admin email@example.com [--name="Ana"] [--password=secret]
chown -R nginx:nginx storage bootstrap/cache   # when run as root
```

`webimage:make-admin {email} {--name=} {--password=}` (`routes/console.php`): lowercases the email; when no user exists, creates one (name defaults to the part before `@`, password to a random 16-character one without symbols) and prints the password; then sets `is_admin = true` and `status = active`. Admins can also be promoted or demoted from `/admin/users/{id}`.
