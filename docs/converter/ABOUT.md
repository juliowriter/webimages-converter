# Converter: User Flow

How a visitor (guest or account) uses the converter from upload to download, how batches live and expire, and the "My images" history page. Read this before changing anything a user sees in the tool.

---

## Where the converter appears

The converter is one Livewire component, `App\Livewire\Converter` (see [COMPONENT.md](COMPONENT.md)), embedded in three kinds of pages:

| Page | View | Embed | Notes |
|------|------|-------|-------|
| Home (`/`, `/pt-br`, `/es`) | `resources/views/marketing/home.blade.php` | `<livewire:converter />` | `hero = true`: shows the H1/lead from `marketing.home` and the `home` promo slot under the files card |
| Use-case pages (`jpg`, `png`, `resize`, `crop`, `overlay` × 3 locales) | `resources/views/marketing/usecase.blade.php` | `<livewire:converter :hero="false" :initial="Seo::USECASE_PRESETS[$page] ?? null" />` | `resize` starts with the built-in preset `web`, `overlay` with `darken` (`App\Support\Seo::USECASE_PRESETS`) |
| Batch page `/b/{uuid}` (route `batches.show`) | `resources/views/converter/batch.blade.php` | `<livewire:converter :batch="$batch" :hero="false" />` | Breadcrumb "My images › Batch of {date}". `MarketingController::batch()` returns 404 unless the visitor owns the batch or is an admin |

Page URLs and SEO are in [../seo-marketing/PAGES.md](../seo-marketing/PAGES.md).

On any page **other than** `/b/{uuid}` (home and every use-case page), a successful `convert()` redirects to `/b/{uuid}`. On the batch page the component stays and polls.

## Step by step

| Step | What happens | Code |
|------|--------------|------|
| 1. Open the page | `mount()` resumes the visitor's latest unfinished draft (status `draft`, not purged, not expired, `file_count > 0`). Otherwise settings come from the flashed `wi_settings` session value (after "New batch"), else `SettingsSchema::defaults()`, else the use-case preset | `Converter::mount()` |
| 2. Human check (guests) | If Turnstile is configured and the guest has not passed it in the last 3 h, the "Quick check" modal opens before the first upload or on convert | `HumanCheck::required()`, `POST /human-check`; see [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md) |
| 3. Drop or pick files | The browser checks type (JPG/PNG/WebP), size (`max_mb`) and room (`max_files`), then calls `$wire.ensureBatch()` to get a batch uuid | `wiConverter.addFiles()` in `public/js/webimage.js` |
| 4. Upload | Files go one per request, two in parallel, to `POST /b/{uuid}/upload` with a progress bar. The server only reads the header, stores the file and queues a preview | `UploadController::store()`; see [FILES.md](FILES.md) |
| 4b. Or pick from Tayon | "From Tayon" opens the Tayon modal (`tayon-open`, mode `pick`); picked items become images with status `importing`, downloaded by the `ImportFromTayon` job | `Converter::addFromTayon()`; see [../tayon-integration/ABOUT.md](../tayon-integration/ABOUT.md) |
| 5. Preview | `MakePreview` (queue `previews`) writes a small WebP preview. The component polls every 2 s until every image has one | [../image-processing/JOBS.md](../image-processing/JOBS.md) |
| 6. Settings | Resize, crop aspect, quality/lossless/metadata/max KB, extra srcset widths, overlays and adjustments, file names, presets. Every change is saved to `batches.settings` | `Converter::updatedSettings()`; settings model in [../image-processing/SETTINGS.md](../image-processing/SETTINGS.md) |
| 7. Edit (optional) | The editor modal (Cropper.js) edits crop, rotate/flip, adjustments and overlays for one image (stored as `images.overrides`) or for all images (batch settings) | `partials/editor`, `Converter::saveEdit()`; see [../image-processing/EDITOR-PREVIEW.md](../image-processing/EDITOR-PREVIEW.md) |
| 8. Convert | Checks the hourly allowance, marks the images `queued` and dispatches one `ProcessImage` per image. Only new images and images whose settings changed are converted; images already converted with identical settings are skipped. The button names what will happen ("Convert 3 new images", "Apply the new settings to 2 images", "All images converted" when nothing is left) ([COMPONENT.md](COMPONENT.md#convert-button)) | `Converter::convert()`; limits in [../accounts/LIMITS.md](../accounts/LIMITS.md) |
| 9. Results | Per image: thumbnail, `W×H · size → W×H · size`, savings pill (`−NN%`), a `Q{n}` pill when quality was lowered to hit the target size, a "Tayon" pill once saved. Actions: download WebP, a dropdown with the extra sizes, "Copy HTML" | `converter.blade.php` |
| 10. Batch actions | Results bar: total savings, `files deleted {when}`, **Download all (ZIP)**, **Save to Tayon**, **New batch** | `FileController::zip()`, `TayonPanel` (mode `save`), `Converter::newBatch()` |

"New batch" keeps the current settings (flashed as `wi_settings`) and redirects to the home page in the current locale. The old batch stays in the history.

### Copy HTML snippet

`resources/views/partials/picture-snippet.blade.php` renders the HTML that "Copy HTML" puts on the clipboard. Files are referenced by their output file names, and `alt` is `Str::headline()` of the original file name:

```html
<img src="my-photo.webp"
     srcset="my-photo-480w.webp 480w, my-photo.webp 1200w"
     sizes="(max-width: 1200px) 100vw, 1200px"
     width="1200" height="800" alt="My Photo" loading="lazy" decoding="async">
```

Without extra sizes it is a single `<img>` with `src`, `width`, `height`, `alt`, `loading="lazy"`, `decoding="async"`.

## Batch lifecycle

A batch (`batches` row, model `App\Models\Batch`) owns its images (`images`) and their outputs (`outputs`). See [../database/SCHEMA.md](../database/SCHEMA.md).

| Status | Meaning | Set by |
|--------|---------|--------|
| `draft` | Files added, not converted yet | `ensureBatch()`, `clearAll()` |
| `queued` | Convert pressed, jobs dispatched | `convert()` |
| `processing` | At least one image queued or processing | `ProcessImage`, `Batch::refreshTotals()` |
| `done` | All submitted images converted | `refreshTotals()` |
| `partial` | Some done, some failed | `refreshTotals()` |
| `failed` | Every image failed | `refreshTotals()` |

`Batch::isBusy()` is true for `queued` and `processing`. While busy the converter is **locked**: no uploads, edits, removals or setting changes. The server enforces it too: `UploadController` answers 409 and `addFromTayon()` refuses with "Wait until the conversion finishes to add more images."; setting changes and presets are reverted with "Settings cannot change while the images are being converted." A batch stuck busy for 6 h is released by `webimage:prune` (its stuck images become `failed`).

Image statuses: `importing` (Tayon download), `pending` (ready), `queued`, `processing`, `done`, `failed`.

### Expiry and purge

| Event | Effect |
|-------|--------|
| `ensureBatch()`, each upload, `addFromTayon()`, `convert()` | `Batch::touchExpiry()`: `expires_at = now + retention` (60 min for guests, 1440 min for accounts; by the batch's `user_id`) |
| Guest signs in or signs up | `GuestClaim::claim()` moves the batches to the account and sets `expires_at = now + 24 h` on those not purged ([../accounts/GUEST-OWNERSHIP.md](../accounts/GUEST-OWNERSHIP.md)) |
| `webimage:prune` (every 10 min) | Expired, non-busy batches: folder deleted, `images.path_original` and `outputs.path` set to null, `purged_at = now`. Rows stay for history and statistics |

Once purged (`Batch::isPurged()`):

- The converter shows a warning ("The files of this batch expired and were deleted. The settings are kept…") with a **New batch** button, hides the drop zone, Tayon button and results bar, disables the settings, and shows a timer icon instead of thumbnails.
- `FileController` answers **410** for previews, outputs and the ZIP; `UploadController` answers 410.
- `ensureBatch()` creates a fresh batch instead of reusing it; so does a Tayon pick (`addFromTayon()`).

## "My images" history

Route `GET /history` (name `history`), component `App\Livewire\History\Index`, view `resources/views/livewire/history/index.blade.php`, layout `layouts.app`, title "My images". Reachable from the sidebar ("My images", also active on `/b/{uuid}`) and the account dropdown in the topbar.

| Part | Behaviour |
|------|-----------|
| Rows | `Batch::ownedByVisitor()->where('file_count', '>', 0)`, newest first, 20 per page (Bootstrap pagination), with `done_count` = images with status `done` |
| Columns | Date (links to `/b/{uuid}`), status pill, `done / file_count`, size (`in → out` and `−NN%` when converted), files (`Deleted` when purged, else `Deleted {when}`), actions |
| Actions | **ZIP** (when not purged and at least one image is done), **Open** (`/b/{uuid}`), delete (hidden while busy) |
| `deleteBatch($uuid)` | Only an owned, non-busy batch; deletes the row (cascades to images and outputs) and its folder (`Batch::deleting` event), toast "Batch deleted" |
| Guest banner | "These batches belong to this browser only. Create a free account to keep files for :h hours and convert :n images per batch." (`:h` = `limits.user.retention_minutes` / 60, `:n` = `limits.user.max_files`) with a **Create free account** button |
| Subtitle | Retention from `Limits::retentionMinutes(auth()->check())`, shown as hours or minutes |
| Empty state | "No images yet." with a link to the converter |

Status labels used on this page: `draft` Not converted, `queued` Waiting, `processing` Converting, `done` Done, `partial` Partly done, `failed` Failed.
