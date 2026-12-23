# Queue Jobs

The four jobs in `app/Jobs` (`MakePreview`, `ProcessImage`, `ImportFromTayon`, `SaveToTayon`), the image status transitions they make, and the supervisor worker that runs them. Read this before changing a job, the worker command or queue settings.

---

## Overview

| Job | Queue | `$tries` | `$timeout` | Encrypted | Dispatched by |
|-----|-------|----------|------------|-----------|---------------|
| `MakePreview` | `previews` | 2 | 60 s | no | `UploadController::store()`, `ImportFromTayon` |
| `ImportFromTayon` | `previews` | 3 (`$backoff = [10, 30]`) | 90 s | yes (`ShouldBeEncrypted`) | `Converter::addFromTayon()` |
| `ProcessImage` | `config('webimage.queue')` = `images` | 2 | 120 s | no | `Converter::convert()` |
| `SaveToTayon` | `default` | 1 | 600 s | yes (`ShouldBeEncrypted`) | `TayonPanel` (save action) |

All four use `Illuminate\Foundation\Queue\Queueable` and set their queue in the constructor with `onQueue()`. The job's `$tries` and `$timeout` take precedence over the worker's `--tries` and `--timeout`. The jobs that carry a Tayon Integration Key (`ImportFromTayon`, `SaveToTayon`) implement `ShouldBeEncrypted`, so the key is encrypted with `APP_KEY` in `jobs.payload` and `failed_jobs.payload`.

## Worker

Example supervisor program:

```ini
[program:webimage-queue]
process_name=%(program_name)s_%(process_num)02d
directory=/path/to/webimage
command=/usr/bin/php -d memory_limit=512M /path/to/webimage/artisan queue:work database --queue=previews,images,default --sleep=2 --tries=2 --timeout=130 --memory=512 --max-jobs=200
user=nginx
numprocs=1
stopwaitsecs=140
stopsignal=INT
```

| Setting | Value | Why |
|---------|-------|-----|
| Queues | `previews,images,default` (priority order) | editor previews and Tayon imports first, conversions next, Tayon saves last |
| Memory | `memory_limit=512M`, `--memory=512` | decoding needs far more than FPM's 128M (see [ABOUT.md](ABOUT.md)) |
| `--max-jobs=200` | restart after 200 jobs | releases leaked memory |
| `user=nginx` | same user as PHP-FPM | files written in `storage/` stay writable by the web |
| `numprocs` | 1 or more | how many conversions run at once |

After code changes: `php artisan queue:restart` (workers finish the current job and restart). Manage the worker with `supervisorctl status|restart webimage-queue:*`; see [../environments/OPERATIONS.md](../environments/OPERATIONS.md).

The `database` connection uses `retry_after` = 660 s (`DB_QUEUE_RETRY_AFTER`, `config/queue.php`). A job reserved for longer than `retry_after` is handed to another worker, so the value is longer than every job timeout (the longest is `SaveToTayon`, 600 s): a running conversion or Tayon save is never started a second time by another worker. `ConverterFlowTest::test_queue_retry_after_is_longer_than_every_job_timeout` enforces it; raise `retry_after` with any job timeout above 600 s.

### config/webimage.php

| Key | Value | Used by |
|-----|-------|---------|
| `queue` | `env('WI_QUEUE', 'images')` | `ProcessImage` constructor. The supervisor command lists `images` literally, so a different `WI_QUEUE` also needs a worker change. |
| `work_dir` | `'work'` (under `storage/app/private`) | `Batch::dir()` |
| `max_side`, `max_pixels`, `max_output_side`, `max_overlays`, `max_sizes`, `imagick_memory`, `imagick_map` | see [PIPELINE.md](PIPELINE.md) and [SETTINGS.md](SETTINGS.md) | `ImageProcessor::fromConfig()`, `SettingsSchema` |

---

## Image status transitions

```
upload ─────────────────────────────► pending ──convert──► queued ──► processing ──► done
tayon pick ──► importing ──import──► pending                                    └──► failed
                       └──────────► failed      (preview error) pending ──► failed
```

| From | To | Where |
|------|----|-------|
| (new) | `pending` | `UploadController::store()` |
| (new) | `importing` | `Converter::addFromTayon()` |
| `importing` | `pending` | `ImportFromTayon::handle()` |
| `importing` | `failed` | `ImportFromTayon` on a Tayon or probe error, or `failed()` |
| any | `failed` | `MakePreview` when the preview cannot be made |
| `pending` / `done` / `failed` | `queued` | `Converter::convert()` (with the new `settings_hash`) |
| `queued` | `processing` | `ProcessImage::handle()` |
| `processing` | `done` / `failed` | `ProcessImage::handle()` / `failed()` |
| `queued` / `processing` (untouched for 6 h, in a batch untouched for 6 h) | `failed` | `webimage:prune` releases stuck work, then `refreshTotals()` ([../environments/OPERATIONS.md](../environments/OPERATIONS.md)) |

Every job that changes an image status then calls `$image->batch->refreshTotals()`, which recomputes `file_count`, `bytes_in`, `bytes_out` and, for submitted batches, the batch status ([../database/SCHEMA.md](../database/SCHEMA.md#batchesstatus)).

---

## MakePreview

`app/Jobs/MakePreview.php`. Builds the oriented ≤ 1600 px WebP used by the file grid and the editor.

```php
public function __construct(public int $imageId)
```

1. Loads `Image::with('batch')`; returns if the image is gone, has no `path_original` or the file is missing (deleted or purged).
2. Creates `{batch dir}/preview/`.
3. `ImageProcessor::preview($image->absOriginal(), $image->previewPath())`.
4. `ImageProcessingException` → `status = failed`, `error = message` (no retry), `refreshTotals()`.
5. Any other exception is retried once; `failed()` then sets `status = failed`, `error = 'The image could not be read. It may be damaged.'` and calls `refreshTotals()`.

The converter shows a spinner and polls while any `pending` image has no preview yet (`Converter::render()` `busy` flag).

## ProcessImage

`app/Jobs/ProcessImage.php`. Converts one image with its effective settings.

```php
public function __construct(public int $imageId, public string $settingsHash)
```

1. Loads `Image::with('batch')`. **Returns without work** when the image is gone, has no `path_original` (purged), its `settings_hash` differs from `$settingsHash` (re-queued with other settings after dispatch), or its status is already `done`.
2. `status = processing`, `error = null`; the batch goes `queued → processing`.
3. `$settings = $image->effectiveSettings()` (current batch settings merged with the overrides).
4. **Temp dir**: output goes to `{outDir}.tmp` (deleted first), so a failure never destroys the previous outputs.
5. `ImageProcessor::process($image->absOriginal(), $settings, $tmp, $image->baseName($settings))`.
6. On `ImageProcessingException`: delete the temp dir, `status = failed`, `error = message`, `processed_at = now()`, `Log::warning('webimage: processing failed', ['image' => uuid, 'error' => previous message])` when there is a previous exception, `refreshTotals()`.
7. On success, **swap**: delete `outDir`, `rename($tmp, outDir)`, delete the image's `outputs` rows, create one row per output (`is_main`, `width`, `height`, `bytes`, `quality`, `path = filename`, `filename`).
8. `status = done`, `bytes_out` = main output bytes, `processed_ms` (from `hrtime`), `processed_at`; `refreshTotals()`.

Other exceptions (timeout, out of memory) are retried once; `failed()` sets `status = failed`, `error = 'The image could not be processed.'`, `processed_at = now()` and refreshes the totals, but only when the image's `settings_hash` still equals the job's. An image re-queued with other settings since is left to the newer job.

## ImportFromTayon

`app/Jobs/ImportFromTayon.php`. Downloads one picked Tayon media item into the batch. See [../tayon-integration/CLIENT.md](../tayon-integration/CLIENT.md).

```php
public function __construct(public int $imageId, public string $token)
```

1. Returns unless the image exists, is `importing` and has a `tayon_media_uid`.
2. Downloads with `TayonMedia::download($token, $uid, "{batch dir}/src/{uuid}.part", max bytes)` where the maximum is `services.tayon.max_download_mb` (`TAYON_MEDIA_MAX_MB`, default 8) MB, then `ImageProcessor::probe()` on the file.
3. `TayonException`: deletes the part file. Rate limited and attempts left → `release(max(5, retryAfter))`. Otherwise `status = failed`, `error = message`, `refreshTotals()`.
4. `ImageProcessingException` (not an image, too large…): deletes the part file, `failed` with the message.
5. Success: renames to `src/{uuid}.{jpg|png|webp}` (from the probed MIME), takes the Tayon `filename` (adds the extension if missing, max 180 chars), sets `status = pending`, `path_original`, `original_name`, `mime`, `bytes_in` (real file size), `width`, `height`; `refreshTotals()`; dispatches `MakePreview`.
6. `failed()` (other exceptions after 3 tries): if the image is still `importing`, `status = failed`, `error = 'Could not import this image from Tayon.'`.

`Converter::convert()` refuses to start while any image is `importing`.

## SaveToTayon

`app/Jobs/SaveToTayon.php`. Uploads converted WebP files to the user's Tayon media library.

```php
public function __construct(public string $batchUuid, public array $outputIds, public string $token,
                            public ?string $folderUid, public ?string $folderTitle)
public static function cacheKey(string $batchUuid): string   // 'tayon-save:'.$batchUuid
```

`TayonPanel` collects the output ids (main files only, or all sizes), skipping purged ones, writes the initial state to the cache and dispatches the job with either an existing folder uid or a new folder title (max 100 chars).

**Progress in the cache** (`tayon-save:{batch uuid}`, TTL 3600 s), polled by `TayonPanel::pollSave()`:

```php
['total' => int, 'done' => int, 'failed' => int, 'error' => ?string, 'finished' => bool]
```

1. Writes the initial state.
2. For each output id: counts as `failed` when the output is gone, its file is missing, or it belongs to another batch.
3. `TayonMedia::upload($token, absPath, filename, $folderUid, $folderTitle, title = filename without extension)`. After the first upload, `$folderUid ??= $item['folder']['uid']`, so the rest go into the folder the first one created.
4. Success: `tayon_saved_uid`, `tayon_saved_at` on the output; `done++`.
5. Rate limited: `sleep(min(30, max(2, retryAfter)))` and retry, up to 3 times per file. Other errors: `failed++`, `error = message`; auth or permission errors set `failed = total − done` (every file not uploaded counts as failed, so progress ends at 100%), `finished = true` and stop the job.
6. The state is written after every file; `finished = true` at the end. `TayonPanel` then dispatches `tayon-saved`.
7. `failed()` (timeout, crash): merges `finished = true`, `error = 'Saving to Tayon failed. Please try again.'` into the cached state.

## Failed jobs

Exhausted jobs land in `failed_jobs`; admins retry or flush them in `/admin/queue` (`Admin\Queue`), which also lists pending jobs per queue and stuck images. `queue:prune-failed --hours=168` runs daily. See [../admin/ABOUT.md](../admin/ABOUT.md) and [../environments/TROUBLESHOOTING.md](../environments/TROUBLESHOOTING.md).
