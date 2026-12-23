# Database Schema

Every table created by `database/migrations/*.php`: columns, types, defaults, indexes, foreign keys, the values of the status-like columns and the shape of every JSON column as the code writes it. Read this before writing a query, a migration or code that fills a JSON column.

---

## Migrations

| File | Tables |
|------|--------|
| `0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens`, `sessions` |
| `0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` |
| `0001_01_01_000002_create_jobs_table.php` | `jobs`, `job_batches`, `failed_jobs` |
| `2026_11_20_000050_create_webimage_tables.php` | `batches`, `images`, `outputs`, `presets`, `tayon_connections`, `admin_actions` |
| `2026_11_20_000100_create_promo_slots_table.php` | `promo_slots` (also seeds one row per `App\Support\Promo::SLOTS` key) |
| `2026_11_25_000100_add_tayon_launch_columns.php` | `users.tayon_account_uid`, `users.created_via`, `tayon_connections.source`, `tayon_connections.tayon_account_uid` |

The app runs on MariaDB (any Laravel database works); tests use SQLite in memory. See [../environments/SETUP.md](../environments/SETUP.md).

## Relationships

```
users 1─* batches 1─* images 1─* outputs
users 1─* presets
users 1─* tayon_connections
users 1─* admin_actions (admin_id, null on delete)
users 1─* promo_slots   (updated_by, null on delete)
```

All `user_id` / `batch_id` / `image_id` foreign keys cascade on delete at the database level. A database cascade does **not** fire the Eloquent `deleting` events that remove files (see [MODELS.md](MODELS.md)), so code that deletes users or batches goes through Eloquent: `User::deleteWithFiles()` deletes each batch model first, and `webimage:prune` deletes empty drafts one by one. The orphan-folder pass of `webimage:prune` removes any folder still left behind.

---

## users

Laravel's users table extended with admin, status, locale and login tracking. Model: `App\Models\User`.

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| `id` | bigint unsigned PK | no | auto | |
| `name` | varchar(255) | no | | |
| `email` | varchar(255) | no | | unique |
| `tayon_account_uid` | varchar(40) | yes | null | unique; the Tayon login linked by the launch ([LAUNCH.md](../tayon-integration/LAUNCH.md)) |
| `created_via` | varchar(16) | no | `'password'` | `password` or `tayon` (created by the launch) |
| `email_verified_at` | timestamp | yes | null | |
| `password` | varchar(255) | no | | bcrypt hash (`hashed` cast) |
| `is_admin` | boolean | no | `false` | admins pass every owner check |
| `status` | varchar(16) | no | `'active'` | indexed; `active` or `blocked` |
| `locale` | varchar(8) | yes | null | `en`, `pt_BR` or `es`; set on register and in the profile |
| `preferences` | json | yes | null | fillable and cast to array, never written by the app |
| `last_login_at` | timestamp | yes | null | set by `Auth\Login` and `Auth\Register` |
| `last_login_ip` | varchar(45) | yes | null | |
| `remember_token` | varchar(100) | yes | null | |
| `created_at`, `updated_at` | timestamp | yes | | |

`status = 'blocked'` is toggled by `Admin\Users` and `Admin\UserShow`; `EnsureNotBlocked`, `Auth\Login` and `Auth\ForgotPassword` refuse blocked users.

## password_reset_tokens

| Column | Type | Notes |
|--------|------|-------|
| `email` | varchar(255) PK | |
| `token` | varchar(255) | hashed token |
| `created_at` | timestamp, nullable | |

## sessions

Created by the default migration. Not used with `SESSION_DRIVER=file` (encrypted sessions).

| Column | Type | Notes |
|--------|------|-------|
| `id` | varchar(255) PK | |
| `user_id` | bigint unsigned, nullable | indexed, no FK constraint |
| `ip_address` | varchar(45), nullable | |
| `user_agent` | text, nullable | |
| `payload` | longtext | |
| `last_activity` | int | indexed |

## cache, cache_locks

Created by the default migration. Not used with `CACHE_STORE=file`.

| Table | Columns |
|-------|---------|
| `cache` | `key` varchar PK, `value` mediumtext, `expiration` int (indexed) |
| `cache_locks` | `key` varchar PK, `owner` varchar, `expiration` int (indexed) |

## jobs

The database queue (`QUEUE_CONNECTION=database`, `retry_after` 660 s from `config/queue.php`, longer than every job timeout so a running job is never handed to a second worker). Queue names: `previews`, `images`, `default`. Read directly by `Admin\Dashboard` (pending count) and `Admin\Queue` (per-queue counts, oldest wait). See [../image-processing/JOBS.md](../image-processing/JOBS.md).

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint unsigned PK | |
| `queue` | varchar(255) | indexed |
| `payload` | longtext | serialized job; encrypted for `ShouldBeEncrypted` jobs |
| `attempts` | tinyint unsigned | |
| `reserved_at` | int unsigned, nullable | set while a worker runs the job |
| `available_at` | int unsigned | |
| `created_at` | int unsigned | |

## job_batches

Created by the default migration; the app does not use Laravel job batching.

| Column | Type |
|--------|------|
| `id` | varchar PK |
| `name` | varchar |
| `total_jobs`, `pending_jobs`, `failed_jobs` | int |
| `failed_job_ids` | longtext |
| `options` | mediumtext, nullable |
| `cancelled_at`, `finished_at` | int, nullable |
| `created_at` | int |

## failed_jobs

Listed, retried and flushed by `Admin\Queue`; pruned after 168 h by the daily `queue:prune-failed --hours=168`.

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint unsigned PK | |
| `uuid` | varchar(255) | unique |
| `connection`, `queue` | text | |
| `payload`, `exception` | longtext | |
| `failed_at` | timestamp | default `CURRENT_TIMESTAMP` |

---

## batches

One conversion session: a set of images with shared settings, owned by a user or a guest browser. Model: `App\Models\Batch`. Files live in `storage/app/private/work/{uuid}/` (see [../image-processing/ABOUT.md](../image-processing/ABOUT.md)).

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| `id` | bigint unsigned PK | no | auto | |
| `uuid` | char(36) | no | | unique; set in `Batch::booted()`; public id in `/b/{uuid}` |
| `user_id` | bigint unsigned FK → `users.id` | yes | null | cascade on delete |
| `guest_token` | char(36) | yes | null | indexed; the `wi_guest` cookie value, null once owned by a user |
| `ip` | varchar(45) | yes | null | IP that created the batch |
| `settings` | json | yes | null | normalized batch settings, see below |
| `status` | varchar(16) | no | `'draft'` | see status values |
| `file_count` | int unsigned | no | 0 | count of all images (any status) |
| `bytes_in` | bigint unsigned | no | 0 | sum of `images.bytes_in` |
| `bytes_out` | bigint unsigned | no | 0 | sum of `images.bytes_out` of `done` images |
| `preset_name` | varchar(255) | yes | null | never written by the app |
| `submitted_at` | timestamp | yes | null | indexed; set by `Converter::convert()` |
| `expires_at` | timestamp | yes | null | indexed; pushed forward by `Batch::touchExpiry()` |
| `purged_at` | timestamp | yes | null | set by `webimage:prune` once the files are deleted |
| `created_at`, `updated_at` | timestamp | yes | | |

Indexes: unique `uuid`; `guest_token`; `expires_at`; `submitted_at`; composite `(user_id, created_at)`.

### batches.status

| Value | Set by | Meaning |
|-------|--------|---------|
| `draft` | default; `Converter::clearAll()` | files being added, never converted (or cleared) |
| `queued` | `Converter::convert()` | conversion jobs dispatched |
| `processing` | `ProcessImage::handle()` (from `queued`), `Batch::refreshTotals()` | at least one image `queued` or `processing` |
| `done` | `Batch::refreshTotals()` | submitted, all finished images are `done` |
| `partial` | `Batch::refreshTotals()` | submitted, some `done` and some `failed` |
| `failed` | `Batch::refreshTotals()` | submitted, none `done`, some `failed` |

`refreshTotals()` only derives `processing/done/partial/failed` when `submitted_at` is set; a draft stays `draft`. `Batch::isBusy()` is true for `queued` and `processing`, which locks the converter UI and blocks `webimage:prune`.

### batches.settings (JSON)

Always the full output of `SettingsSchema::normalize()`:

```json
{
  "resize": {"mode": "none", "width": null, "height": null, "percent": 100, "upscale": false},
  "crop": {"aspect": "original", "rect": null},
  "output": {"quality": 80, "lossless": false, "strip": true, "target_kb": null},
  "sizes": [],
  "overlays": [],
  "adjust": {"brightness": 0, "contrast": 0, "saturation": 0, "grayscale": false, "blur": 0, "rotate": 0, "flip_h": false, "flip_v": false},
  "background": {"mode": "none", "color": "#ffffff"},
  "naming": {"mode": "slug", "custom": ""}
}
```

`crop.rect` is `{x, y, w, h}` fractions or null; each overlay is `{type, x, y, w, h, color, opacity, feather, invert, radius, direction}`. Every key, range and default is in [../image-processing/SETTINGS.md](../image-processing/SETTINGS.md).

## images

One source file in a batch. Model: `App\Models\Image`.

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| `id` | bigint unsigned PK | no | auto | |
| `uuid` | char(36) | no | | unique; file names and URLs use it |
| `batch_id` | bigint unsigned FK → `batches.id` | no | | cascade on delete |
| `position` | int unsigned | no | 0 | order in the batch (max + 1 on add) |
| `source` | varchar(8) | no | `'upload'` | `upload` or `tayon` |
| `tayon_media_uid` | varchar(64) | yes | null | Tayon media uid when `source = tayon` |
| `original_name` | varchar(255) | no | | client file name (limited to 180 chars) |
| `mime` | varchar(32) | no | | `image/jpeg`, `image/png`, `image/webp` |
| `bytes_in` | bigint unsigned | no | 0 | source size |
| `width`, `height` | int unsigned | no | 0 | displayed size (EXIF orientation applied), from `ImageProcessor::probe()` |
| `path_original` | varchar(255) | yes | null | `{uuid}.{jpg|png|webp}` under `{batch dir}/src/`; null while importing and after purge |
| `overrides` | json | yes | null | per-image editor settings, see below |
| `settings_hash` | char(40) | yes | null | sha1 of the settings of the last dispatched conversion |
| `status` | varchar(16) | no | `'pending'` | see status values |
| `error` | varchar(255) | yes | null | user-facing failure message |
| `processed_ms` | int unsigned | yes | null | conversion time |
| `bytes_out` | bigint unsigned | no | 0 | size of the main output |
| `processed_at` | timestamp | yes | null | set on done and on failure |
| `created_at`, `updated_at` | timestamp | yes | | |

Indexes: unique `uuid`; `(batch_id, position)`; `(status, processed_at)`.

### images.status

| Value | Set by | Meaning |
|-------|--------|---------|
| `importing` | `Converter::addFromTayon()` | waiting for `ImportFromTayon` to download the file |
| `pending` | default (`UploadController::store()`), `ImportFromTayon` | file present, not converted (or settings changed) |
| `queued` | `Converter::convert()` | `ProcessImage` dispatched |
| `processing` | `ProcessImage::handle()` | being converted |
| `done` | `ProcessImage::handle()` | outputs written |
| `failed` | any job on error | `error` holds the reason |

### images.overrides (JSON)

Written only by `Converter::saveEdit()` with scope `image`; each section is normalized and complete:

```json
{"crop": {"aspect": "16:9", "rect": {"x": 0.1, "y": 0.05, "w": 0.8, "h": 0.6}}, "adjust": {...all adjust keys...}, "overlays": [...]}
```

`Converter::resetOverrides()` sets it back to null. `SettingsSchema::merge()` also accepts `resize`, `output`, `background` and `naming` sections here, but the app never writes them.

### images.settings_hash

Computed in `Converter::convert()`:

```php
sha1(json_encode($image->effectiveSettings($settings)).'|'.$image->baseName($image->effectiveSettings($settings)))
```

A `done` image whose hash matches and that has outputs is skipped. The hash is passed to `ProcessImage`, which returns without work if the image's hash changed after dispatch.

## outputs

One WebP file produced for an image: the main file plus one per srcset width. Model: `App\Models\Output`.

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| `id` | bigint unsigned PK | no | auto | |
| `image_id` | bigint unsigned FK → `images.id` | no | | cascade on delete |
| `is_main` | boolean | no | `true` | `false` for srcset copies |
| `width`, `height` | int unsigned | no | | |
| `bytes` | bigint unsigned | no | | |
| `quality` | tinyint unsigned | yes | null | WebP quality used; null for lossless |
| `path` | varchar(255) | yes | null | file name under `{batch dir}/out/{image uuid}/`; null after purge |
| `filename` | varchar(255) | no | | download name, e.g. `my-photo.webp`, `my-photo-768w.webp` |
| `tayon_saved_uid` | varchar(64) | yes | null | Tayon media uid after `SaveToTayon` |
| `tayon_saved_at` | timestamp | yes | null | |
| `created_at`, `updated_at` | timestamp | yes | | |

`ProcessImage` deletes and recreates an image's outputs on every successful conversion.

## presets

Settings saved by an account (max 30 per user, enforced in `Converter::savePreset()`). Model: `App\Models\Preset`. Built-in presets are code (`App\Support\Presets`), not rows. See [../converter/PRESETS.md](../converter/PRESETS.md).

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint unsigned PK | |
| `user_id` | bigint unsigned FK → `users.id` | cascade on delete |
| `name` | varchar(80) | unique per user (`(user_id, name)`) |
| `settings` | json | normalized settings (same shape as `batches.settings`) with `crop.rect` forced to null |
| `created_at`, `updated_at` | timestamp | |

## tayon_connections

Saved Tayon Integration Keys of an account. Model: `App\Models\TayonConnection`. See [../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md).

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint unsigned PK | |
| `user_id` | bigint unsigned FK → `users.id` | cascade on delete |
| `source` | varchar(16), default `'manual'` | `manual` (saved by the user) or `tayon_launch` (the automatic key, at most one per user) |
| `tayon_account_uid` | varchar(40), nullable, indexed | set on `tayon_launch` rows |
| `label` | varchar(255) | user label, or the Tayon account name |
| `token` | text | the Integration Key, encrypted with `APP_KEY` (`encrypted` cast) |
| `last_used_at` | timestamp, nullable | the most recent one is the default connection (`TayonSession`) |
| `created_at`, `updated_at` | timestamp | |

## admin_actions

Audit log of admin actions, written only through `AdminAction::log()`. Model: `App\Models\AdminAction`.

| Column | Type | Notes |
|--------|------|-------|
| `id` | bigint unsigned PK | |
| `admin_id` | bigint unsigned FK → `users.id`, nullable | null on delete |
| `action` | varchar(32) | see below |
| `target_type` | varchar(32) | `user`, `batch`, `job`, `promo_slot` |
| `target_id` | bigint unsigned, nullable | |
| `meta` | json, nullable | context, see below |
| `created_at`, `updated_at` | timestamp | |

| action | target_type | meta | Written by |
|--------|-------------|------|------------|
| `block`, `unblock` | `user` | `{email}` | `Admin\Users`, `Admin\UserShow` |
| `promote`, `demote` | `user` | `{email}` | `Admin\UserShow` |
| `delete` | `user` | `{email, name}` | `Admin\UserShow` |
| `delete` | `batch` | `{uuid, files}` | `Admin\BatchShow` |
| `retry` | `job` | `{uuid}` | `Admin\Queue` |
| `forget` | `job` | `{uuid}` | `Admin\Queue` |
| `flush` | `job` | `{}` | `Admin\Queue` |
| `promo.update` | `promo_slot` | `{key, mode}` | `Admin\Promos` |
| `promo.remove_image` | `promo_slot` | `{key, breakpoint}` | `Admin\Promos` |

## promo_slots

The Tayon promo blocks shown in the sidebar and on the home page. Model: `App\Models\PromoSlot`. See [../admin/PROMOS.md](../admin/PROMOS.md).

| Column | Type | Null | Default | Notes |
|--------|------|------|---------|-------|
| `id` | bigint unsigned PK | no | auto | |
| `key` | varchar(32) | no | | unique; `sidebar` or `home` (`Promo::SLOTS`) |
| `mode` | varchar(8) | no | `'html'` | `off`, `html` or `image` |
| `html` | json | yes | null | locale → HTML: `{"en": "...", "pt_BR": "...", "es": "..."}` |
| `images` | json | yes | null | breakpoint → `{file, w, h}`; breakpoints `desktop` (sidebar), `lg`/`md`/`sm` (home) |
| `link_url` | varchar(500) | yes | null | click target |
| `alt` | json | yes | null | locale → alt text |
| `updated_by` | bigint unsigned FK → `users.id` | yes | null | null on delete |
| `created_at`, `updated_at` | timestamp | yes | | |

The migration inserts one row per slot with `mode = html`, `html = Promo::defaultHtml($key)`, `images = {}`, `alt = {}` and `link_url = Promo::link($key, 'en')`.
