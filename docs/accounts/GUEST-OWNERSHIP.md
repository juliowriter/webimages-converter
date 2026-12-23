# Guest Ownership

How anonymous visitors own batches through the `wi_guest` cookie, how ownership is checked everywhere, and how a guest's batches move into an account at sign-in or sign-up.

---

## The visitor: `app/Support/Visitor.php`

| Member | Behaviour |
|--------|-----------|
| `COOKIE` | `'wi_guest'` |
| `userId(): ?int` | `auth()->id()` |
| `guestToken(): ?string` | The static token set by the middleware; otherwise the `wi_guest` cookie if it is a valid UUID; otherwise null |
| `setGuestToken(string)` | Sets the static token (middleware, tests) |
| `reset()` | Clears the static token (tests) |

## The cookie: `app/Http/Middleware/EnsureGuestToken.php`

Runs on every `web` request (first of the appended middleware in `bootstrap/app.php`). If the request has no `wi_guest` cookie holding a UUID, it creates `Str::uuid()` and queues the cookie. It then calls `Visitor::setGuestToken()`, so the token is known on the very first request.

| Cookie attribute | Value |
|------------------|-------|
| Name | `wi_guest` |
| Value | UUID v4 |
| Lifetime | 2 years (`60 * 24 * 365 * 2` minutes) |
| HttpOnly | yes |
| SameSite | `lax` |
| Encrypted | no: excluded with `encryptCookies(except: ['wi_guest'])` |

Every browser gets one, signed in or not. Tests send it with `withUnencryptedCookie(Visitor::COOKIE, $uuid)`.

## Ownership checks: `app/Models/Concerns/OwnedByVisitor.php`

Trait used by `App\Models\Batch`. A row belongs either to a user (`user_id`) or to a browser (`user_id` null, `guest_token` set), never both.

| Method | Behaviour |
|--------|-----------|
| `scopeOwnedByVisitor(Builder)` | Signed in: `where user_id = id`. Guest: `whereNull(user_id)` and `guest_token = token` (or `'-'` when there is no token, which matches nothing) |
| `isOwnedByVisitor(): bool` | Signed in: `user_id === id`. Guest: `user_id` null, `guest_token` not null and `hash_equals(guest_token, Visitor::guestToken())` |
| `fillOwner(): static` | Sets `user_id` to the user id and `guest_token` to the token for guests (null for accounts). Called when `Converter::ensureBatch()` creates a batch |

Images and outputs have no owner columns; they are checked through their batch (`$image->batch`).

### Where it is enforced

| Place | Check | Admin bypass |
|-------|-------|--------------|
| `Converter::mount()` with a batch | `isOwnedByVisitor()` else 404 | yes (`is_admin`) |
| `Converter::batch()` (every action) | same, returns null otherwise | yes |
| `MarketingController::batch()` (`/b/{uuid}`) | same, 404 | yes |
| `FileController::authorizeBatch()` (preview, output, ZIP) | same, 404; purged → 410 | yes |
| `UploadController::store()` | `isOwnedByVisitor()` else 404 | yes (`is_admin`) |
| `History\Index` (list and `deleteBatch`) | `Batch::ownedByVisitor()` | no (admins see their own batches only; all batches are at `/admin/batches`) |
| `Converter::mount()` draft pickup | `Batch::ownedByVisitor()` | no |

Admins pass through `auth()->user()?->is_admin`; see [../admin/ABOUT.md](../admin/ABOUT.md).

Signing out does not hand batches back to the browser: after `GuestClaim` they belong to the account only.

## Claiming guest batches: `app/Support/GuestClaim.php`

`GuestClaim::claim(User $user, ?string $guestToken): int`

```php
$mine = fn () => Batch::whereNull('user_id')->where('guest_token', $guestToken);
$mine()->whereNull('purged_at')->update(['expires_at' => now()->addMinutes(Limits::retentionMinutes(true))]); // 24 h
return $mine()->update(['user_id' => $user->id, 'guest_token' => null]);
```

- Returns the number of batches moved (0 without a token). Every guest batch moves, purged ones too (they stay in the history).
- Called by `Login::authenticate()` and `Register::register()`. Both read `Visitor::guestToken()` **before** signing in.
- Batches that still have their files (`purged_at` null) get the account retention (24 h from now), so files kept as a guest survive longer after signing up. A purged batch keeps its old `expires_at`.
- `Register` uses the count for its welcome toast: "Welcome! Your :n batch(es) of images are now saved in your account."

Test: `test_signing_up_claims_guest_batches` in `tests/Feature/ConverterFlowTest.php` (user id set, guest token cleared, expiry more than 20 h ahead).

## Other per-visitor state

| State | Where | Per |
|-------|-------|-----|
| Hourly image allowance | `RateLimiter` keys `img:u:{id}` or `img:g:{token}` + `img:ip:{ip}` | account, or guest cookie and IP ([LIMITS.md](LIMITS.md)) |
| Human check | session key `wi_human_until` | browser session ([../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md)) |
| Tayon key | session `tayon_token` / `tayon_connection_id` / `tayon_off` (`App\Support\TayonSession`) | browser session or saved connection ([../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md)) |
