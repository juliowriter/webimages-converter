# Database

The MariaDB schema (from `database/migrations`) and the Eloquent models in `app/Models` that read and write it.

## Documents

| Document | Description |
|----------|-------------|
| [SCHEMA.md](SCHEMA.md) | Every table and column (Laravel's users, sessions, cache, jobs, failed_jobs plus batches, images, outputs, presets, tayon_connections, admin_actions, promo_slots): types, defaults, indexes, FKs, status values, JSON shapes (settings, overrides, promo maps), settings_hash formula, admin action catalogue |
| [MODELS.md](MODELS.md) | Every model and the OwnedByVisitor trait: fillable/guarded, casts, hidden, model events (uuid, file deletion, cache forget), relations, every public method (dir, refreshTotals, touchExpiry, effectiveSettings, baseName, maskedToken, forKey…), on-disk path layout, and the callers of each |

## Quick Reference

- Ownership: `batches.user_id` or `batches.guest_token` (the `wi_guest` cookie); check with `isOwnedByVisitor()` / `scopeOwnedByVisitor()`, admins pass via `users.is_admin`.
- Batch status: `draft → queued → processing → done | partial | failed`; image status: `importing → pending → queued → processing → done | failed`.
- Files: `storage/app/private/work/{batch uuid}/{src,preview,out/{image uuid}}`; purge nulls `images.path_original` and `outputs.path` and sets `batches.purged_at`, rows stay.
- `tayon_connections.token` is encrypted with `APP_KEY`; sessions and cache use files, so the `sessions` and `cache` tables are unused.
- FKs cascade at the database level, which skips the Eloquent `deleting` events that remove files: delete users with `User::deleteWithFiles()`.
