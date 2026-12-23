# Image Processing Overview

What happens to an image from upload to downloadable WebP, which component does each step, and why all decoding runs on the queue. Start here before touching `ImageProcessor`, `SettingsSchema`, the jobs or the editor.

---

## The life of an image

| Step | Where | What happens | Image status |
|------|-------|--------------|--------------|
| 1. Batch | `Converter::ensureBatch()` | The uploader asks for a batch uuid; a `draft` batch is created with the current normalized settings, owned by the visitor. | |
| 2. Upload | `UploadController::store()` (`POST /b/{uuid}/upload`) | One file per request. Checks owner (or admin), scripted client, human check, purge, busy batch (409), file count and size, then `ImageProcessor::probe()` reads the **header only** (`getimagesize`, EXIF orientation). Stores the file as `src/{image uuid}.{ext}`, creates the `images` row, dispatches `MakePreview`. | `pending` |
| 2b. Tayon import | `Converter::addFromTayon()` → `ImportFromTayon` | Instead of an upload: a row is created first, the job downloads the media item, probes it, renames it into `src/`, then dispatches `MakePreview`. | `importing` → `pending` |
| 3. Preview | `MakePreview` → `ImageProcessor::preview()` | Decodes the original, writes an oriented WebP of at most 1600 px (`preview/{uuid}.webp`) for the file grid and the editor. | unchanged (or `failed`) |
| 4. Edit | `partials/editor.blade.php` + `public/js/webimage.js` | Crop, rotate/flip, adjustments and overlays are previewed in the browser on the preview file and saved with `Converter::saveEdit()` as per-image `overrides` or batch settings. | unchanged |
| 5. Convert | `Converter::convert()` | Normalizes the settings, computes each image's `settings_hash`, skips images already done with the same hash, applies the hourly limit, dispatches `ProcessImage` per image. Batch becomes `queued`. | `queued` |
| 6. Process | `ProcessImage` → `ImageProcessor::process()` | Runs the full pipeline into `out/{uuid}.tmp`, swaps it into `out/{uuid}`, recreates the `outputs` rows, updates the batch totals. | `processing` → `done` / `failed` |
| 7. Results | `FileController` | Serves previews, outputs (`?dl=1` to download) and the batch ZIP after an owner check; 410 once purged. Optional `SaveToTayon` uploads outputs to the Tayon library. | |
| 8. Purge | `webimage:prune` (every 10 min) | Deletes the batch folder after `expires_at` (1 h guests, 24 h accounts); rows stay with `path_original`/`outputs.path` null and `purged_at` set. | |

The converter component is documented in [../converter/COMPONENT.md](../converter/COMPONENT.md), file serving in [../converter/FILES.md](../converter/FILES.md), limits and retention in [../accounts/LIMITS.md](../accounts/LIMITS.md).

## Components

| File | Role | Document |
|------|------|----------|
| `app/Services/ImageProcessor.php` | The Imagick pipeline: probe, preview, process, encode. No Laravel dependencies except `config()` in `fromConfig()` and `__()` for messages. | [PIPELINE.md](PIPELINE.md) |
| `app/Services/ImageProcessingException.php` | A `RuntimeException` whose message is safe to show to the user. | [PIPELINE.md](PIPELINE.md) |
| `app/Services/SettingsSchema.php` | The single source of truth for settings: defaults, clamping, presets of aspect, merge of overrides. | [SETTINGS.md](SETTINGS.md) |
| `app/Jobs/MakePreview.php`, `ProcessImage.php`, `ImportFromTayon.php`, `SaveToTayon.php` | Queue jobs. | [JOBS.md](JOBS.md) |
| `public/js/webimage.js`, `resources/views/partials/editor.blade.php` | Live preview in the browser that mirrors the server pipeline. | [EDITOR-PREVIEW.md](EDITOR-PREVIEW.md) |
| `config/webimage.php` | Size guards, Imagick limits, queue name, work dir. | [../architecture/CONFIG.md](../architecture/CONFIG.md) |
| `resources/icc/srgb.icc` | sRGB profile used to convert embedded colour profiles. | |

`ImageProcessor` is bound in `app/Providers/AppServiceProvider.php` as `fn () => ImageProcessor::fromConfig()`, so every job and `UploadController` gets one configured from `config/webimage.php`.

## Why everything heavy runs on the queue

PHP-FPM usually has `memory_limit = 128M`. ImageMagick 7 is normally built as Q16-HDRI: each RGBA pixel is 4 float channels (16 bytes), so a 50-megapixel image needs about 800 MB of pixel cache, and even a 12-megapixel phone photo needs about 190 MB. Decoding in a web request would exhaust the FPM worker. The rule:

- **Web requests never decode images.** `UploadController` only calls `probe()`, which reads the header with `getimagesize()` and EXIF with `exif_read_data()`.
- **Every decode happens in a queue job**: `MakePreview`, `ProcessImage`, `ImportFromTayon` (probe only, then `MakePreview`).
- The worker runs `php -d memory_limit=512M ... queue:work --memory=512` (see [JOBS.md](JOBS.md)), and `ImageProcessor::read()` caps Imagick itself at 256 MB of heap and 512 MB of memory-mapped cache per process; beyond that Imagick moves the pixel cache to disk, which is slower but does not crash.
- Oversized sources are refused before decoding: `probe()` rejects anything wider or taller than `max_side` (12000 px) or above `max_pixels` (50 MP), the guard against decompression bombs.

A queue also keeps the web tier responsive (conversions of 50 files would exceed any HTTP timeout), lets previews run ahead of conversions (queue `previews` before `images`), and lets one worker setting (`numprocs`) control CPU use.

## Coordinates and frames

| Value | Relative to |
|-------|-------------|
| `crop.rect` `{x, y, w, h}` | the source **after** EXIF auto-orient and the user's rotate/flip, as fractions 0..1 |
| centre crop from `crop.aspect` | the same rotated source |
| overlay box `{x, y, w, h}` | the **final frame** (after crop, resize, fill-crop and pad), as fractions 0..1 |
| `adjust.blur` | thousandths of the image width at the adjust step (after resize) |
| overlay `feather` | percent of a quarter of `min(width, height)` of the final frame |

Fractions make one setting valid for every image of a batch and for the preview (1600 px) and the full-size original alike.

## Supported formats

| Input | Output |
|-------|--------|
| JPEG, PNG, WebP (first frame only, `readImage($src.'[0]')`); detected from the file header, not the extension | WebP only: one main file plus optional smaller srcset widths, lossy (quality 1–100, optional size target) or lossless |

Transparency is kept end to end: the canvas background is transparent, rotation fills with transparent, and overlays composite with `ATOP` so they never paint transparent areas.
