# Converter Files: Upload, Serving and Storage

How files enter (`app/Http/Controllers/UploadController.php`), how previews, outputs and ZIPs are served (`app/Http/Controllers/FileController.php`), and where everything lives on disk. Use it when touching uploads, downloads, ownership or storage paths.

---

## Routes

| Method | URL | Name | Action | Middleware |
|--------|-----|------|--------|------------|
| POST | `/b/{batch:uuid}/upload` | `batches.upload` | `UploadController@store` | `throttle:uploads` |
| GET | `/b/{batch:uuid}/zip` | `batches.zip` | `FileController@zip` | web |
| GET | `/img/{image:uuid}/preview` | `images.preview` | `FileController@preview` | web |
| GET | `/img/{image:uuid}/out/{output}` | `outputs.show` | `FileController@output` (`output` numeric) | web |
| GET | `/fake-tayon/{file}` | `fake-tayon` | `FileController@fakeTayon` (`[a-z0-9_-]+\.(jpg\|png\|webp)`) | web |
| POST | `/human-check` | `human-check` | `HumanCheckController@store` | `throttle:20,1` |

The `uploads` rate limiter (`AppServiceProvider::boot()`): 120 requests per minute per user id (or IP), and 1000 per hour per IP. It limits raw requests; the hourly image allowance is separate ([../accounts/LIMITS.md](../accounts/LIMITS.md)). Full route list: [../architecture/ROUTES.md](../architecture/ROUTES.md).

## Upload: `UploadController::store(Request, Batch, ImageProcessor)`

One file per request (field `file`). The browser sends files one by one with a progress bar. Only the image header is read here; decoding happens in the queue so PHP-FPM memory stays low.

Checks, in order:

| # | Check | Response |
|---|-------|----------|
| 1 | `$batch->isOwnedByVisitor()` or `is_admin` (admins pass, as everywhere) | 404 |
| 2 | `HumanCheck::looksScripted($request)`: no or short (< 20 chars) user agent, library/headless UA, or no `Accept-Language`. Logged with `HumanCheck::logBlocked('upload', 'scripted')` | 403 "Your browser could not be verified. Please reload the page." |
| 3 | `HumanCheck::required()` | 403 `{ok: false, error: "Please confirm you are human and try again.", human: false}` |
| 4 | `$batch->isPurged()` | 410 "This batch has expired. Start a new one." |
| 5 | `$batch->isBusy()` (`queued`/`processing`) | 409 "Wait until the conversion finishes to add more images." |
| 6 | `images()->count() >= Limits::maxFiles()` | 422. Accounts: "A batch can have up to :n images." Guests: "Guests can add up to :n images per batch. Create a free account for up to :m." |
| 7 | Missing or invalid upload | 422 "The upload failed. Please try again." |
| 8 | `getSize() > Limits::maxBytes()` | 422 ":name is larger than :mb MB." |
| 9 | `ImageProcessor::probe()` throws `ImageProcessingException` (not an image, not JPG/PNG/WebP, over `max_side` 12000 px or `max_pixels` 50 MP) | 422 `"{name}: {message}"` |

Errors are JSON `{ok: false, error}`. On success:

1. Creates the `Image`: new uuid, `position = max + 1`, `source = upload`, `original_name` (max 180 chars), `mime`, `bytes_in`, `width`, `height`, `path_original = {uuid}.{jpg|png|webp}`, `status = pending`.
2. Moves the file to `{batch dir}/src/{path_original}`.
3. `touchExpiry()`, `save()`, `refreshTotals()`.
4. Dispatches `MakePreview($image->id)` (queue `previews`).
5. Returns `{ok: true, image: "<uuid>"}`.

Bot checks are described in [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md).

## Serving: `FileController`

Every response goes through `authorizeBatch(Batch)`:

```php
abort_unless($batch->isOwnedByVisitor() || auth()->user()?->is_admin, 404);
abort_if($batch->isPurged(), 410, __('These files have expired and were deleted.'));
```

Someone else's file is a 404 (not 403), so uuids cannot be probed. After `webimage:prune` every file of the batch is a 410.

| Method | Response |
|--------|----------|
| `preview(Image)` | 404 without a preview file. `image/webp`, `Cache-Control: private, max-age=3600` |
| `output(Request, Image, int $output)` | Output must belong to the image (`findOrFail`) and exist on disk (else 404). `image/webp`, `Cache-Control: private, max-age=600`. `Content-Disposition` is `attachment` when `?dl=1`, else `inline`, with `$o->filename` and an ASCII fallback (`Str::ascii`, or `image.webp`) |
| `zip(Batch)` | 404 when no image is `done`. Builds `{batch dir}/webimage-{first 8 uuid chars}-{8 random chars}.zip` (a new file per download, so two concurrent downloads of one batch never write the same ZIP) with every existing output of every done image, stored without compression (`CM_STORE`, WebP is already compressed). Duplicate names (case-insensitive) become `name-2.webp`, `name-3.webp`… Downloaded as `webimage-YYYY-MM-DD-HHMMSS.zip` (`application/zip`) and deleted after sending |
| `fakeTayon(string $file)` | Only when `config('services.tayon.fake')`; else 404. Serves sample images of the demo library from `FakeTayonMedia::dir()`; a name starting with `uploads-` maps to `uploads/…`. `Cache-Control: public, max-age=86400` |

URLs are built by `Output::url(bool $download)` (`route('outputs.show', [image uuid, output id])` plus `?dl=1`) and `route('images.preview', $uuid)`.

## Storage layout

Root: `storage/app/private/{config('webimage.work_dir')}` (default `work`). Each batch has its own folder:

```
storage/app/private/work/{batch uuid}/        Batch::dir()
├── src/{image uuid}.{jpg|png|webp}           Image::absOriginal()   (images.path_original)
├── preview/{image uuid}.webp                 Image::previewPath()
├── out/{image uuid}/{filename}.webp          Image::outDir() + outputs.path
│                                             Output::absPath()
└── webimage-{uuid8}-{random8}.zip            temporary, one per download, deleted after sending
```

| Helper | Returns |
|--------|---------|
| `Batch::dir()` | `storage_path('app/private/'.config('webimage.work_dir').'/'.$uuid)` |
| `Image::absOriginal()` | `{dir}/src/{path_original}` |
| `Image::previewPath()` | `{dir}/preview/{uuid}.webp` |
| `Image::hasPreview()` | `is_file(previewPath())` |
| `Image::outDir()` | `{dir}/out/{uuid}` (`ProcessImage` writes to `{outDir}.tmp` and renames it) |
| `Output::absPath()` | `{outDir}/{path}`, or null when `path` is null (purged) |
| `Output::exists()` | `path` set and the file exists |

Output file names come from `Image::baseName()` (slug, original or custom name) and the srcset width suffix, for example `my-photo.webp` and `my-photo-200w.webp`; see [../image-processing/PIPELINE.md](../image-processing/PIPELINE.md).

### Deletion

| Trigger | What is removed |
|---------|-----------------|
| `Image::deleting` event (`removeImage`, `clearAll`) | Original, preview, output folder |
| `Batch::deleting` event (history delete, admin delete) | The whole batch folder |
| `User::deleteWithFiles()` (account deletion, admin user delete) | Each batch through Eloquent (`Batch::deleting`), then the user |
| `webimage:prune` | Folders of expired batches (rows kept, paths nulled), empty drafts older than 1 day (through Eloquent), and folders older than 1 h with no live (non-purged) batch |

The database foreign key cascade does not fire `Batch::deleting`, so users and empty drafts are deleted through Eloquent; the orphan sweep of `webimage:prune` removes any folder left behind. Details of the prune command: [../accounts/LIMITS.md](../accounts/LIMITS.md#pruning-webimageprune).

Tests use `work_dir = work-testing` (`tests/Feature/ConverterFlowTest.php`).
