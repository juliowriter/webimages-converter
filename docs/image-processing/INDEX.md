# Image Processing

How images become WebP: the Imagick pipeline in `ImageProcessor`, the settings schema, the queue jobs and worker, and the browser editor that previews the same steps.

## Documents

| Document | Description |
|----------|-------------|
| [ABOUT.md](ABOUT.md) | Life of an image from upload to purge (upload → preview → edit → convert → serve), which file does each step, why decoding only runs on the queue (PHP-FPM 128M, Q16-HDRI memory), coordinate frames, supported formats |
| [PIPELINE.md](PIPELINE.md) | `app/Services/ImageProcessor.php` method by method: probe guard, read (resource limits, ICC → sRGB, auto-orient), rotate/flip, crop, resize modes + unsharp, adjust, pad/blur background, overlay masks (ATOP, gradient band, vignette, feather, invert), blur() for large sigma, strip, WebP encode + target-size binary search, srcset widths, preview(), ImageProcessingException messages |
| [SETTINGS.md](SETTINGS.md) | `app/Services/SettingsSchema.php`: every setting key with type, default, clamp and meaning; ASPECTS, SIZE_CHOICES, OVERLAY_TYPES, GRADIENT_DIRECTIONS; normalize/merge/defaults/overlay/aspectRatio/summary; per-image overrides; settings_hash formula; which UI writes which settings |
| [JOBS.md](JOBS.md) | MakePreview, ProcessImage, ImportFromTayon, SaveToTayon: queue, tries, timeout, encryption, step-by-step behaviour, image status transitions, settings_hash skip, temp-dir swap, `tayon-save:{uuid}` cache progress; supervisor worker command and the queue settings in config/webimage.php |
| [EDITOR-PREVIEW.md](EDITOR-PREVIEW.md) | `public/js/webimage.js` + `partials/editor.blade.php`: wiEditor, Cropper.js 1.6.2 options, transformImage, CSS-filter adjustments, wiOverlaySvg, the formulas that must match the server (gradient band, vignette t^1.6 diagonal, feather sigma, blur per width), saveEdit/clearEffects/resetOverrides, known preview differences |

## Quick Reference

- Pipeline: probe → read (sRGB, auto-orient) → rotate/flip → crop → resize (+unsharp) → adjust → pad → overlays → strip → encode (+ srcset).
- Crop rect = fractions of the rotated source; overlay box = fractions of the final frame; blur = `v/1000 × width`; feather sigma = `feather/100 × min(W,H) × 0.25`.
- Never decode in a web request: `UploadController` only calls `probe()`; all decoding is in jobs (worker `memory_limit=512M`).
- Worker: `queue:work database --queue=previews,images,default --tries=2 --timeout=130 --memory=512 --max-jobs=200`; run `php artisan queue:restart` after code changes.
- Change a visual step on the server → change `public/js/webimage.js` too, and the reverse.
