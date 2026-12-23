# Eloquent Models

Every model in `app/Models` and the `OwnedByVisitor` trait: mass assignment, casts, hidden fields, model events, relations, every public method and scope, and the code that calls them. Read this before using or changing a model; the tables themselves are in [SCHEMA.md](SCHEMA.md).

---

## Overview

| Model | Table | Mass assignment | Traits |
|-------|-------|-----------------|--------|
| `App\Models\User` | `users` | `$fillable = name, email, password, locale, preferences` | `HasFactory`, `Notifiable` |
| `App\Models\Batch` | `batches` | `$guarded = ['id']` | `OwnedByVisitor` |
| `App\Models\Image` | `images` | `$guarded = ['id']` | |
| `App\Models\Output` | `outputs` | `$guarded = ['id']` | |
| `App\Models\Preset` | `presets` | `$guarded = ['id']` | |
| `App\Models\TayonConnection` | `tayon_connections` | `$guarded = ['id']` | |
| `App\Models\AdminAction` | `admin_actions` | `$guarded = ['id']` | |
| `App\Models\PromoSlot` | `promo_slots` | `$guarded = ['id']` | |

`User` is the only model with a `$fillable` list: `is_admin`, `status`, `last_login_at` and `last_login_ip` are set with `forceFill()` (login, register, `webimage:make-admin`, admin screens) or `update()` on the guarded-free models.

## Files on disk

`Batch`, `Image` and `Output` compute their file paths; nothing stores absolute paths.

```
storage/app/private/{config('webimage.work_dir') = 'work'}/{batch uuid}/   Batch::dir()
    src/{image uuid}.{jpg|png|webp}                                          Image::absOriginal()  (images.path_original)
    preview/{image uuid}.webp                                                Image::previewPath()
    out/{image uuid}/{filename}.webp                                         Image::outDir() + outputs.path
```

---

## OwnedByVisitor (trait)

`app/Models/Concerns/OwnedByVisitor.php`. Used by `Batch`. Rows are owned by a signed-in user (`user_id`) or by an anonymous browser (`guest_token` = the `wi_guest` cookie, read by `App\Support\Visitor`). See [../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md).

| Method | Behaviour |
|--------|-----------|
| `scopeOwnedByVisitor(Builder $q)` | Signed in: `where user_id = Visitor::userId()`. Guest: `whereNull user_id` and `guest_token = Visitor::guestToken()` (or `'-'` when there is no cookie, which matches nothing). Column names are table-qualified. |
| `isOwnedByVisitor(): bool` | Signed in: `user_id` equals the user id. Guest: `user_id` is null, `guest_token` is set, and `hash_equals()` with the cookie token. |
| `fillOwner(): static` | Sets `user_id` to the current user, and `guest_token` to the cookie token only when there is no user. |

Admins are not handled here: callers add `|| auth()->user()?->is_admin` (`Converter::mount()`, `Converter::batch()`, `FileController`).

| Caller | Uses |
|--------|------|
| `Converter::mount()` | `Batch::ownedByVisitor()` to resume the latest non-empty draft; `isOwnedByVisitor()` for `/b/{uuid}` |
| `Converter::batch()` | `isOwnedByVisitor()` on every action |
| `Converter::ensureBatch()` | `fillOwner()` on a new batch |
| `History\Index` | `Batch::ownedByVisitor()` for the history list |
| `UploadController`, `FileController`, `MarketingController`, `TayonPanel` | `isOwnedByVisitor()` |

`App\Support\GuestClaim::claim()` moves guest batches to the account on login or sign-up with a mass `update()` (`user_id`, `guest_token = null`, `expires_at = now + user retention`).

---

## User

`app/Models/User.php`, extends `Illuminate\Foundation\Auth\User`.

| Item | Value |
|------|-------|
| Casts | `email_verified_at` datetime, `last_login_at` datetime, `password` hashed, `is_admin` boolean, `preferences` array |
| Hidden | `password`, `remember_token` |

| Relation | Type | Target |
|----------|------|--------|
| `batches()` | HasMany | `Batch` |
| `images()` | HasManyThrough | `Image` through `Batch` |
| `presets()` | HasMany | `Preset` |
| `tayonConnections()` | HasMany | `TayonConnection` |

| Method | Returns | Used by |
|--------|---------|---------|
| `isBlocked()` | `status === 'blocked'` | `EnsureNotBlocked` middleware, `Auth\Login`, `Auth\ForgotPassword`, `Admin\Users`, `Admin\UserShow` |

Relations in use: `presets()` (`Converter`, `Account\Profile`, `Admin\UserShow`), `tayonConnections()` (`UsesTayonConnection`, `TayonSession`, `Account\Profile`, `Admin\UserShow`), `batches()` and `images()` (`Admin\UserShow`). `deleteWithFiles(): void` deletes the user's batches through Eloquent (`$this->batches()->get()->each->delete()`, so `Batch::deleting` removes each folder), then the user; the database cascade removes images, outputs, presets and connections. `Account\Profile::deleteAccount()` and `Admin\UserShow::deleteUser()` call it.

## Batch

`app/Models/Batch.php`.

| Item | Value |
|------|-------|
| Casts | `settings` array, `submitted_at` / `expires_at` / `purged_at` datetime |
| `creating` event | `uuid ??= Str::uuid()`, `settings ??= SettingsSchema::defaults()` |
| `deleting` event | `File::deleteDirectory($this->dir())` (only for model deletes, not query deletes) |

| Relation | Type | Notes |
|----------|------|-------|
| `user()` | BelongsTo `User` | |
| `images()` | HasMany `Image` | ordered by `position`, then `id` (use `reorder()` before aggregates) |
| `outputs()` | HasManyThrough `Output` through `Image` | |

| Method | Behaviour | Used by |
|--------|-----------|---------|
| `dir(): string` | `storage_path('app/private/'.config('webimage.work_dir').'/'.$uuid)` | `Image` paths, `UploadController`, `ImportFromTayon`, `FileController` (ZIP), `webimage:prune` |
| `isPurged(): bool` | `purged_at !== null` | `Converter`, `UploadController` (410), `FileController` (410), history and admin views |
| `isBusy(): bool` | status is `queued` or `processing` | `Converter` (locks edits; `settingsLocked()`, `addFromTayon()`), `UploadController` (409), `History\Index`, views |
| `settingsNormalized(): array` | `SettingsSchema::normalize($this->settings)` | `Converter::mount()`, `Admin\BatchShow` |
| `touchExpiry(): void` | `expires_at = now + Limits::retentionMinutes(user_id !== null)`; does not save | `Converter::ensureBatch()`, `addFromTayon()`, `convert()`; `UploadController::store()` |
| `refreshTotals(): void` | One grouped query over images (`status, COUNT, SUM(bytes_in), SUM(bytes_out)`). Sets `file_count` (all images), `bytes_in` (all), `bytes_out` (done only) and, when `submitted_at` is set, `status`: any queued/processing → `processing`; done and failed → `partial`; only done → `done`; only failed → `failed`; otherwise unchanged. Saves with `forceFill()`. | every job (`MakePreview` too, on failure), `UploadController`, `Converter::removeImage()/clearAll()/addFromTayon()/convert()`, `webimage:prune` (stuck batches) |
| `savingsPercent(): ?int` | `round((1 - bytes_out / sum(bytes_in of done images)) * 100)`, null when nothing is done | `converter.blade.php` results bar |

## Image

`app/Models/Image.php`.

| Item | Value |
|------|-------|
| Casts | `overrides` array, `processed_at` datetime |
| `creating` event | `uuid ??= Str::uuid()` |
| `deleting` event | unlinks the original (if `path_original`), the preview, and deletes `outDir()` |

| Relation | Type | Notes |
|----------|------|-------|
| `batch()` | BelongsTo `Batch` | always eager-load (`Image::with('batch')`): every path method goes through it |
| `outputs()` | HasMany `Output` | ordered `is_main` desc, then `width` desc |

| Method | Behaviour | Used by |
|--------|-----------|---------|
| `mainOutput(): ?Output` | first loaded output with `is_main` (uses the loaded collection) | `converter.blade.php` |
| `absOriginal(): string` | `{batch dir}/src/{path_original}` | `MakePreview`, `ProcessImage` |
| `previewPath(): string` | `{batch dir}/preview/{uuid}.webp` | `MakePreview`, `FileController::preview()` |
| `outDir(): string` | `{batch dir}/out/{uuid}` | `ProcessImage` (temp dir swap), `Output::absPath()` |
| `hasPreview(): bool` | `is_file(previewPath())` | `Converter::render()` (busy flag), `FileController`, `converter.blade.php` (editor button) |
| `effectiveSettings(?array $batchSettings = null): array` | `SettingsSchema::merge($batchSettings ?? batch->settings ?? [], $overrides)` | `ProcessImage`, `Converter::convert()` (hash), `converter.blade.php` (editor data) |
| `baseName(array $settings): string` | Output file name without extension, from `settings.naming`: `slug` → `Str::slug(Str::ascii(original))`; `original` → original name minus characters outside `[\w\-. ]`; `custom` → slug of the custom name plus `-{position+1}` when the batch has more than one file (empty custom falls back to the original name, then slugged). Trims `.- `, falls back to `image-{position+1}`, limited to 90 chars. | `ProcessImage`, `Converter::convert()` (part of the hash) |
| `savingsPercent(): ?int` | `round((1 - bytes_out / bytes_in) * 100)` for `done` images, else null | `converter.blade.php` |

Mass deletes (`$b->images()->where(...)->update(...)`) skip these events; `Converter::removeImage()` and `clearAll()` delete through the model so the files go too.

## Output

`app/Models/Output.php`.

| Item | Value |
|------|-------|
| Casts | `is_main` boolean, `tayon_saved_at` datetime |

| Relation / method | Behaviour | Used by |
|-------------------|-----------|---------|
| `image()` | BelongsTo `Image` | |
| `absPath(): ?string` | `{image outDir}/{path}`, null when `path` is null (purged) | `FileController`, `SaveToTayon` |
| `exists(): bool` | `path` set and the file exists. This method shares its name with Eloquent's `$exists` property (a different PHP symbol). | `FileController`, `SaveToTayon`, `converter.blade.php` |
| `url(bool $download = false): string` | `route('outputs.show', [image uuid, id])`, plus `?dl=1` to download | `converter.blade.php` |

## Preset

`app/Models/Preset.php`. Casts `settings` to array; `user()` BelongsTo `User`. Written by `Converter::savePreset()` (`updateOrCreate` by name), read by `Converter::applyPreset('u:{id}')`, listed in `Account\Profile` and `Admin\UserShow`. See [../converter/PRESETS.md](../converter/PRESETS.md).

## TayonConnection

`app/Models/TayonConnection.php`.

| Item | Value |
|------|-------|
| Casts | `token` encrypted (`APP_KEY`), `last_used_at` datetime |
| Hidden | `token` |

| Relation / method | Behaviour | Used by |
|-------------------|-----------|---------|
| `user()` | BelongsTo `User` | |
| `maskedToken(): string` | `'••••'` plus the last 4 characters of the decrypted token | `account/profile.blade.php`, `tayon-panel.blade.php` |

Created in `UsesTayonConnection` (with `last_used_at = now()`), touched on use; `TayonSession` picks the latest by `last_used_at`. Rotating `APP_KEY` makes every saved token unreadable. See [../tayon-integration/CLIENT.md](../tayon-integration/CLIENT.md).

## AdminAction

`app/Models/AdminAction.php`. Casts `meta` to array; `admin()` BelongsTo `User` via `admin_id`.

| Method | Behaviour |
|--------|-----------|
| `static log(string $action, string $type, ?int $id, array $meta = []): void` | Creates a row with `admin_id = auth()->id()`. Called by `Admin\Users`, `Admin\UserShow`, `Admin\BatchShow`, `Admin\Queue`, `Admin\Promos`; the values are listed in [SCHEMA.md](SCHEMA.md#admin_actions). |

## PromoSlot

`app/Models/PromoSlot.php`. Casts `html`, `images`, `alt` to array.

| Item | Behaviour |
|------|-----------|
| `saved` / `deleted` events | `Cache::forget("promo:{key}")` |
| `static forKey(string $key): ?self` | `Cache::rememberForever("promo:$key")` of the row's raw attributes (or `false` when missing), rebuilt with `newFromBuilder()`; no query per page view. Used by `partials/promo.blade.php`. |
| `localizedHtml(): string` | `html[app locale]`, falling back to `html['en']`, trimmed |
| `localizedAlt(): string` | same for `alt` |
| `sources(): array` | uploaded images in `Promo::SLOTS[key]['breakpoints']` order: `[bp => {file, w, h, media}]` |
| `isVisible(): bool` | `html` mode: localized HTML not empty; `image` mode: at least one source; `off`: false. Used by `partials/promo.blade.php` and `admin/promos.blade.php`. |

`Admin\Promos` creates missing slots with `firstOrCreate(['key' => $key], ['mode' => 'off', ...])` and writes `updated_by`. See [../admin/PROMOS.md](../admin/PROMOS.md).
