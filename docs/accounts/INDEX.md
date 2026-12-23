# Accounts

Users and visitors: sign-in, sign-up, password reset, the Account page, admin and blocked flags, how guests own batches through the `wi_guest` cookie, and the per-tier limits and file retention.

## Documents

| Document | Description |
|----------|-------------|
| [AUTH.md](AUTH.md) | `Auth\{Login,Register,ForgotPassword,ResetPassword}` step by step (rate-limit keys, messages), logout route, `Account\Profile` actions (profile, password, Tayon connections, presets, delete account), `EnsureNotBlocked` and `AdminOnly` middleware, `is_admin`/`status` columns, reset email through `RexsetMailer`, `webimage:make-admin` |
| [GUEST-OWNERSHIP.md](GUEST-OWNERSHIP.md) | `Visitor`, `EnsureGuestToken` and the `wi_guest` cookie attributes, the `OwnedByVisitor` trait (`isOwnedByVisitor`, `scopeOwnedByVisitor`, `fillOwner`), where ownership is enforced and where admins bypass it, `GuestClaim` on login/sign-up with the 24 h expiry extension |
| [LIMITS.md](LIMITS.md) | Tiers (guest 10 files × 15 MB, 20/h, 1 h; account 50 × 25 MB, 50/h, 24 h; Tayon connected: no hourly limit), `config/webimage.php` keys and env vars, every `Limits` method and RateLimiter key, where each limit is enforced and its message, `touchExpiry`, the `webimage:prune` command and schedule |

## Quick Reference

- Make an admin: `php artisan webimage:make-admin email@example.com` (then `chown -R nginx:nginx storage bootstrap/cache` if run as root).
- Non-admins get a 404 on `/admin/*`; blocked users are signed out on their next request.
- Guest ownership = `batches.user_id` null + `batches.guest_token` = the unencrypted `wi_guest` cookie (UUID, 2 years).
- Hourly allowance keys: `img:u:{id}` for accounts, `img:g:{token}` and `img:ip:{ip}` for guests (highest wins).
- `webimage:prune` runs every 10 minutes: deletes expired files, keeps the rows.
