# Limits and Retention

Batch size, file size, hourly image allowance and file retention per visitor tier (`app/Support/Limits.php`, `config/webimage.php`), where each limit is enforced, the messages users see, and the `webimage:prune` command that deletes expired files.

---

## Tiers

| | Guest | Account | Tayon connected |
|--|-------|---------|-----------------|
| Files per batch | 10 | 50 | tier of the visitor |
| Max file size | 15 MB | 25 MB | tier of the visitor |
| Images converted per hour | 20 | 50 | **no limit** |
| File retention | 60 min | 1440 min (24 h) | tier of the visitor |

"Tayon connected" means `TayonSession::connected()`: an Integration Key verified in this session (guests or accounts) or a saved connection on the account, re-checked with Tayon (`me()`) at most every 10 minutes per session: a key Tayon rejects (revoked or deleted) stops counting, and a key keeps counting while Tayon cannot be reached ([../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md)). It removes the hourly limit only; batch and file size limits stay those of guest or account.

## Configuration: `config/webimage.php`

| Key | Env | Default |
|-----|-----|---------|
| `limits.guest.max_files` | `WI_GUEST_MAX_FILES` | 10 |
| `limits.guest.max_mb` | `WI_GUEST_MAX_MB` | 15 |
| `limits.guest.per_hour` | `WI_GUEST_PER_HOUR` | 20 |
| `limits.guest.retention_minutes` | `WI_GUEST_RETENTION` | 60 |
| `limits.user.max_files` | `WI_USER_MAX_FILES` | 50 |
| `limits.user.max_mb` | `WI_USER_MAX_MB` | 25 |
| `limits.user.per_hour` | `WI_USER_PER_HOUR` | 50 |
| `limits.user.retention_minutes` | `WI_USER_RETENTION` | 1440 |
| `limits.tayon_per_hour` | (none) | `null` = unlimited |
| `max_sizes` | | 6 extra srcset widths |
| `work_dir` | | `work` (under `storage/app/private`) |

Image dimension limits (`max_side`, `max_pixels`, `max_output_side`, `max_overlays`) are processing limits: [../image-processing/SETTINGS.md](../image-processing/SETTINGS.md). All config keys: [../architecture/CONFIG.md](../architecture/CONFIG.md).

## `App\Support\Limits`

| Method | Returns |
|--------|---------|
| `isUser(): bool` | `auth()->check()` |
| `tier(): string` | `'user'` or `'guest'` |
| `maxFiles(): int` | `limits.{tier}.max_files` |
| `maxMb(): int` | `limits.{tier}.max_mb` |
| `maxBytes(): int` | `maxMb() * 1024 * 1024` |
| `retentionMinutes(bool $user): int` | `limits.{user\|guest}.retention_minutes` (by the argument, not by the current visitor) |
| `tayonConnected(): bool` | `TayonSession::connected()` |
| `perHour(): ?int` | `limits.tayon_per_hour` (null) when Tayon is connected, else `limits.{tier}.per_hour` |
| `keys(): array` (protected) | Accounts: `['img:u:{id}']`. Guests: `['img:g:{guest token or -}', 'img:ip:{ip}']` |
| `remaining(): ?int` | null when unlimited; else `max(0, perHour - highest attempts over the keys)` |
| `hit(int $n)` | Unless `$n < 1` or unlimited: `RateLimiter::increment($key, 3600, $n)` on every key |
| `resetsInMinutes(): int` | Longest `RateLimiter::availableIn()` over the keys, in minutes rounded up, at least 1 |

Guests are counted on both the cookie and the IP and the higher count wins, so clearing cookies does not reset the allowance. Counters live in the cache store (file cache). The window is a fixed hour from the first hit of each key.

## Where limits are enforced

| Limit | Where | Message |
|-------|-------|---------|
| Files per batch (browser) | `wiConverter.addFiles()`: files beyond the room get an error before upload | "A batch can have up to :n images." |
| Busy batch (server) | `UploadController::store()`: `isBusy()` → 409; `Converter::addFromTayon()` refuses with a notice | "Wait until the conversion finishes to add more images." |
| Files per batch (server) | `UploadController::store()`: `images()->count() >= maxFiles()` → 422 | Accounts: "A batch can have up to :n images." Guests: "Guests can add up to :n images per batch. Create a free account for up to :m." |
| Files per batch (Tayon) | `Converter::addFromTayon()` adds up to the room | "A batch can have up to :n images." / "Only :n images were added: a batch can have up to :max." |
| File size (browser) | `addFiles()` against `maxBytes`; a 413 from the web server shows the same text | "{name} is larger than :mb MB." |
| File size (server) | `UploadController::store()`: `getSize() > maxBytes()` → 422 | ":name is larger than :mb MB." |
| Images per hour | `Converter::convert()`: the whole to-do list must fit in `remaining()`; then `Limits::hit(count)` | See below |
| Raw upload requests | `throttle:uploads`: 120/min per user or IP, 1000/hour per IP (`AppServiceProvider`) | HTTP 429 |

Only `convert()` consumes the hourly allowance, counting each image actually queued. Images skipped because they are already converted with the same settings do not count; converting again with new settings counts again.

### Hourly limit messages

When the to-do list exceeds `remaining()`, `convert()` sets `$notice` and queues nothing:

| Case | First sentence |
|------|----------------|
| `remaining() === 0` | "You reached the limit of :n images per hour. Try again in :m min." |
| otherwise | "You can convert :r more images this hour (limit :n per hour)." |

Second sentence: accounts get "Connect your Tayon account to convert without an hourly limit."; guests get "Create a free account for :u images per hour, or connect Tayon for no hourly limit." (`:u` = `limits.user.per_hour`).

Under the convert button the view always shows the allowance: "No hourly limit: your Tayon account is connected." or ":r of :n images left this hour." plus "Get :n with a free account" (guests, links to `register`) or "Connect Tayon for no limit" (accounts, opens the Tayon modal).

The drop zone shows "Up to :n images, :mb MB each." and, before any upload, "Your images are processed on our server and deleted automatically after :t."

## Retention

`Batch::touchExpiry()` sets `expires_at = now + retentionMinutes($this->user_id !== null)`. It is called by `Converter::ensureBatch()`, `UploadController::store()`, `Converter::addFromTayon()` and `Converter::convert()`, so expiry counts from the last upload or conversion. `GuestClaim::claim()` sets it to now + 24 h when a guest signs in, for the claimed batches that are not purged ([GUEST-OWNERSHIP.md](GUEST-OWNERSHIP.md)).

## Pruning: `webimage:prune`

Defined in `routes/console.php`, scheduled `everyTenMinutes()->withoutOverlapping()` (cron runs `schedule:run`).

| Step | Selection | Action |
|------|-----------|--------|
| 0. Stuck work | Batches `queued`/`processing` with `updated_at` older than 6 h; their images `queued`/`processing` with `updated_at` older than 6 h | Set those images `failed` ("The image could not be processed."), `refreshTotals()`: the batch leaves the busy state and expires normally |
| 1. Expired batches | `purged_at` null, `expires_at` set and past, status not `queued`/`processing`, in chunks of 100 | Delete `Batch::dir()`, set `images.path_original = null` and `outputs.path = null`, set `purged_at = now`. Rows stay |
| 2. Empty drafts | `file_count = 0` and `created_at` older than 1 day | Delete each batch through Eloquent, so `Batch::deleting` removes its folder (uploader opened, no file added) |
| 3. Orphan folders | Folders in `storage/app/private/{work_dir}` with no non-purged batch of that uuid and `filemtime` older than 1 hour | Delete the folder |

Output: "Released {n} stuck images, purged {n} batches, deleted {n} empty drafts and {n} orphan folders."

Busy batches are never purged mid-conversion; they are picked up on a later run, and a batch stuck busy for 6 h is released by step 0. The other scheduled entry is `queue:prune-failed --hours=168` (daily).

```bash
php artisan webimage:prune
php artisan schedule:list
```

What users see after a purge: [../converter/ABOUT.md](../converter/ABOUT.md#expiry-and-purge). Operations: [../environments/OPERATIONS.md](../environments/OPERATIONS.md).

## Tests

`tests/Feature/ConverterFlowTest.php`: `test_upload_rejects_bad_files_and_enforces_batch_limits`, `test_hourly_limits_guest_account_and_tayon`, `test_account_limit_is_50_per_hour` (accounts 50/50, guests 20/10), `test_prune_deletes_expired_files_and_keeps_rows` (ZIP is 410 afterwards), `test_prune_releases_stuck_batches_and_deleting_a_user_deletes_files`, `test_a_revoked_tayon_key_stops_counting_as_connected` (the hourly limit comes back once Tayon rejects the key).
