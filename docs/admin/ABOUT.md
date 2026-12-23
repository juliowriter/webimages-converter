# Admin Area

The `/admin` pages for admins (`users.is_admin`): the menu, the dashboard metrics, users and user detail with block/admin/delete actions, batches and batch detail, the queue page, and the `AdminAction` audit log. Promo boxes are in [PROMOS.md](PROMOS.md).

---

## Access and menu

All admin routes are in `routes/web.php` under `Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')`. `AdminOnly` answers 404 to anyone without `is_admin` ([../accounts/AUTH.md](../accounts/AUTH.md#middleware)). Every component uses `#[Layout('layouts.app')]`.

| Menu label | Route name | URL | Component | Icon |
|------------|-----------|-----|-----------|------|
| Dashboard | `admin.dashboard` | `/admin` | `App\Livewire\Admin\Dashboard` | `mdi-view-dashboard-outline` |
| Users | `admin.users` | `/admin/users` | `Admin\Users` | `mdi-account-multiple-outline` |
| (detail) | `admin.users.show` | `/admin/users/{user}` | `Admin\UserShow` | |
| All batches | `admin.batches` | `/admin/batches` | `Admin\Batches` | `mdi-image-multiple` |
| (detail) | `admin.batches.show` | `/admin/batches/{batch}` (by id) | `Admin\BatchShow` | |
| Queue | `admin.queue` | `/admin/queue` | `Admin\Queue` | `mdi-tray-full` |
| Promo boxes | `admin.promos` | `/admin/promos` | `Admin\Promos` | `mdi-bullhorn-outline` |

The menu is built in `resources/views/layouts/partials/navbar.blade.php` (`$admin` array, only when `auth()->user()?->is_admin`) and shown under an "Admin" section title after the public items (Convert images, My images, How it works, Account). Views are in `resources/views/livewire/admin/`.

Outside `/admin`, admins pass every batch ownership check: they can open any `/b/{uuid}` and its previews, outputs and ZIP ([../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md#where-it-is-enforced)).

## Dashboard (`Admin\Dashboard`)

Property `days` (7, 30 or 90; anything else falls back to 30), switched with a segmented control. The period starts at the start of day `days - 1` days ago. "Done" images are images with status `done` and `processed_at` in the period.

### Stat tiles

| Tile | Value | Footer |
|------|-------|--------|
| Images today | done images with `processed_at >= today` | ":n in the period" (done in period) |
| Total converted | all done images ever | ":p% by guests in the period" (done images whose batch has no `user_id`) |
| Data saved | `sum(bytes_in) - sum(bytes_out)` of done images in period (min 0) | "−:p% on average" (`1 - out/in`) |
| Accounts | `User::count()` | "+:n new · :b blocked" (signed up in period, `status = blocked`) |
| Processing | average `processed_ms` of done images, in seconds | ":f% failed · :q in queue" (failed images updated in period over done + failed; rows in `jobs`), links to the queue page |

### Charts and cards

| Card | Data |
|------|------|
| Images converted per day | Stacked bars, accounts vs guests, one bar per day (ApexCharts from `public/plugins/apexcharts/`) |
| Megabytes in and out per day | Original MB vs WebP MB |
| New accounts per day | Users created per day |
| Sources and Tayon | Images created in period by `source` (`upload`, `tayon`) with shares; outputs with `tayon_saved_at` in period ("files saved to Tayon") |
| Features used | Over batches submitted in the period (latest 5000, settings normalized): share with overlays, adjustments, extra sizes, max file size, lossless; plus images with `overrides` updated in period ("images edited individually") |
| Resize modes / Crop formats | Share of batches per `resize.mode` (top 7) and `crop.aspect` (top 6) |
| Latest batches | 8 most recently submitted batches: when, owner (user link or "Guest"), status, image count, size in → out |
| Most active accounts | Top 8 users by done images in period, with data saved |

Chart data is embedded as JSON in `<script id="dash-data">`; charts re-render on `theme-changed` and when Livewire morphs that element.

## Users (`Admin\Users`)

| Feature | Details |
|---------|---------|
| Filters | `status` (`#[Url]`): `all`, `active`, `blocked`, `admins` (`is_admin`). `search` (`#[Url]`, debounce 300 ms): `LIKE` on name or email, `%` and `_` escaped. Any change resets the page |
| List | Newest first, 25 per page, with `batches_count` and `images_count`; columns user (admin pill), status, batches, images, created, last sign-in |
| `toggleBlock(int $id)` | Not on yourself. Flips `status` between `active` and `blocked`; when blocking also clears `remember_token`. Logs `block` / `unblock`. Toast "User blocked" / "User unblocked". Confirm text: "Block this user? They will be signed out." |

The blocked user is signed out on the next request by `EnsureNotBlocked`.

## User detail (`Admin\UserShow`)

`userId` is `#[Locked]`. Header: name, status and admin pills, email, member since, last sign-in and IP. Actions (hidden on your own account):

| Method | Behaviour | Log action |
|--------|-----------|------------|
| `toggleBlock()` | Same as on the list | `block` / `unblock` |
| `toggleAdmin()` | Flips `is_admin`, toast "Saved" | `promote` / `demote` |
| `deleteUser()` | Logs first (meta email, name), deletes the user with `User::deleteWithFiles()` (batches through Eloquent so their folders go at once; database cascade to images, outputs, presets, connections), flash toast "User deleted", redirect to `admin.users` | `delete` |

Stat tiles: batches, images (and how many converted), data saved (done images `in → out`), Tayon ("Connected" when the user has saved connections) and preset count. Cards: the latest 50 batches (links to batch detail) and the "Admin log": last 20 `AdminAction` rows targeting this user (`target_type = user`).

## Batches (`Admin\Batches`)

Every batch with `file_count > 0`, newest first, 30 per page.

| Filter | Values |
|--------|--------|
| `owner` (`#[Url]`) | `all`, `accounts` (`user_id` set), `guests` (`user_id` null) |
| `status` (`#[Url]`) | empty (any) or `draft`, `queued`, `processing`, `done`, `partial`, `failed` |

Columns: created (link to detail), owner, status, images, size in → out, files ("Deleted" when purged, else time to expiry), IP.

Both list pages (`Admin\Users`, `Admin\Batches`) use Livewire pagination; their `updating()` hook calls `resetPage()` so a new filter or search starts on page 1.

## Batch detail (`Admin\BatchShow`)

`batchId` is `#[Locked]`. Shows owner (or "Guest"), IP, status, when the files were or will be deleted, and a one-line settings summary (`SettingsSchema::summary()`). Table per image: position, original name (Custom pill when it has overrides, error text), source, status, original `W×H · size`, main WebP `W×H · size` and `+n` extra sizes, processing time.

| Action | Behaviour |
|--------|-----------|
| Open as owner | Link to `/b/{uuid}` (hidden when purged): the normal converter, accessible through the admin bypass |
| `deleteBatch()` | Logs `delete` (`target_type = batch`, meta uuid and file count), deletes the batch and its folder, flash toast "Batch deleted", redirect to `admin.batches` |

## Queue (`Admin\Queue`)

The view polls every 10 s (`wire:poll.10s`).

| Section | Data |
|---------|------|
| Pending tiles | Rows of `jobs` grouped by queue: `previews` ("Previews and Tayon imports"), `images` ("Conversions"), `default` ("Saving to Tayon"); count, how many are reserved (running) and the oldest `available_at`, or "idle" |
| Failed jobs tile | `failed_jobs` count and ":n images stuck for 15+ min" |
| Stuck warning | Images `queued`/`processing` with `updated_at` older than 15 min: "Check that the worker is running: supervisorctl status webimage-queue:*" |
| Failed jobs table | Latest 50 `failed_jobs`: when, job class (`displayName` basename), queue, first line of the exception (220 chars) |
| Latest image errors | Last 10 images with status `failed` and an `error`, linked to their batch detail |

| Method | Runs | Log action |
|--------|------|------------|
| `retry(string $uuid)` | `queue:retry` for that failed job; toast "Job sent back to the queue" | `retry` (`target_type = job`, meta uuid) |
| `forget(string $uuid)` | `queue:forget`; toast "Removed" | `forget` (`target_type = job`, meta uuid) |
| `flush()` | `queue:flush` (all failed jobs, confirm "Delete all failed jobs?"); toast "Failed jobs cleared" | `flush` |

Failed jobs older than 168 h are pruned daily (`queue:prune-failed --hours=168`). Queue and worker setup: [../image-processing/JOBS.md](../image-processing/JOBS.md), [../environments/OPERATIONS.md](../environments/OPERATIONS.md).

## Audit log (`App\Models\AdminAction`)

Table `admin_actions`: `admin_id` (users, null on delete), `action` (32), `target_type` (32), `target_id` (nullable), `meta` (JSON), timestamps. Relation `admin()`.

```php
AdminAction::log(string $action, string $type, ?int $id, array $meta = []); // admin_id = auth()->id()
```

| `action` | `target_type` | Written by | `meta` |
|----------|---------------|-----------|--------|
| `block`, `unblock` | `user` | `Users::toggleBlock`, `UserShow::toggleBlock` | email |
| `promote`, `demote` | `user` | `UserShow::toggleAdmin` | email |
| `delete` | `user` | `UserShow::deleteUser` | email, name |
| `delete` | `batch` | `BatchShow::deleteBatch` | uuid, files |
| `retry`, `forget`, `flush` | `job` | `Queue::retry`, `Queue::forget`, `Queue::flush` | uuid (retry, forget) |
| `promo.update`, `promo.remove_image` | `promo_slot` | `Promos::save`, `Promos::removeImage` | key, mode / breakpoint |

The log is shown only on the user detail page (user targets). Other entries are read in the database:

```sql
SELECT created_at, admin_id, action, target_type, target_id, meta FROM admin_actions ORDER BY id DESC LIMIT 50;
```

Tests: `test_admin_pages` in `tests/Feature/ConverterFlowTest.php` (every admin page renders for an admin, `/admin` is 404 for others).
