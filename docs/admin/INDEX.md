# Admin

The `/admin` area for users with `is_admin`: dashboard statistics, user and batch management, queue health and the Tayon promo boxes, plus the `AdminAction` audit log.

## Documents

| Document | Description |
|----------|-------------|
| [ABOUT.md](ABOUT.md) | Admin routes and navbar menu; `Admin\Dashboard` metrics and charts (7/30/90 days); `Users` filters and block/unblock; `UserShow` block, make/remove admin, delete; `Batches` filters and `BatchShow` delete / open as owner; `Queue` pending per queue, failed jobs retry/forget/flush, stuck images; `AdminAction` log and every action it records |
| [PROMOS.md](PROMOS.md) | Promo slots `sidebar` and `home` (`App\Support\Promo`), `promo_slots` table and cached `PromoSlot::forKey()`, modes off/html/image, per-locale HTML with English fallback, one image per breakpoint, `Admin\Promos` save/remove/restore/preview, `partials/promo.blade.php`, the `/promo/{file}` route, tests |

## Quick Reference

- Make an admin: `php artisan webimage:make-admin email@example.com`; non-admins get 404 on `/admin/*`.
- Admins can open any batch at `/b/{uuid}` ("Open as owner" on the batch detail page).
- Stuck images = `queued`/`processing` for 15+ minutes: check `supervisorctl status webimage-queue:*`.
- Promo images live in `storage/app/private/promos/{sha1}.{ext}` and are served at `/promo/{file}` with an immutable cache header.
