# Converter Component

Reference for `app/Livewire/Converter.php` and its view `resources/views/livewire/converter.blade.php`: every property and method, the events, polling, the locked/purged/busy states, the partials and the human-check modal. Use it when changing the converter's server logic or markup.

---

## Properties

| Property | Type | Locked | Purpose |
|----------|------|--------|---------|
| `$batchUuid` | `?string` | yes | The current batch. `null` until the first upload or Tayon pick |
| `$settings` | `array` | no | Raw batch settings bound to the form (`wire:model.live="settings.*"`). Normalized with `SettingsSchema::normalize()` whenever stored |
| `$presetName` | `string` | no | Name field of "Save these settings as a preset" (accounts only) |
| `$hero` | `bool` | no | Show the hero header and the `home` promo slot (true only on the home page) |
| `$initial` | `?string` | yes | Built-in preset key a use-case page starts with (`web`, `darken`) |
| `$notice` | `string` | no | Warning shown under the drop zone (limits, nothing to convert, imports pending, batch busy) |
| `$onBatchPage` | `bool` | yes | True on `/b/{uuid}`. When false, `convert()` redirects to the batch page |

## Methods

### Lifecycle and helpers

| Method | Behaviour |
|--------|-----------|
| `mount(?Batch $batch = null, bool $hero = true, ?string $initial = null)` | With a batch: 404 unless `isOwnedByVisitor()` or admin; loads its normalized settings and sets `onBatchPage`. Without: resumes the latest owned draft (`status = draft`, `purged_at` null, `expires_at > now`, `file_count > 0`); else uses `session('wi_settings')` or `SettingsSchema::defaults()`; when there is no `wi_settings` and `$initial` names a built-in preset, its settings are used |
| `batch(): ?Batch` (protected) | Loads the batch by uuid; returns it only if owned by the visitor or the user is an admin |
| `render()` | Loads images with outputs, counts `pendingWork()` by kind and passes the view data below |
| `settingsLocked(): bool` (protected) | True when the batch `isBusy()`: restores `$settings` from the saved batch settings and sets the notice "Settings cannot change while the images are being converted." (`ProcessImage` reads the batch settings when it runs) |

### Files

| Method | Behaviour |
|--------|-----------|
| `ensureBatch(): string` | Called by the uploader before the first file. 403 when `HumanCheck::required()`. If there is no usable batch (none, or purged) creates one: `ip`, normalized settings, `status = draft`, `fillOwner()`, `touchExpiry()`. Returns the uuid |
| `removeImage(string $uuid)` | Ignored when busy. Deletes the image (files removed by `Image::deleting`) and calls `refreshTotals()` |
| `clearAll()` | Ignored when busy. Deletes every image, refreshes totals, resets the batch to `draft` with `submitted_at = null` |
| `newBatch()` | Flashes the normalized settings as `wi_settings`, clears `batchUuid`, redirects to `Seo::url('home')` |
| `addFromTayon(array $items)` | `#[On('tayon-picked')]`. Needs `TayonSession::token()`. A busy batch refuses with the notice "Wait until the conversion finishes to add more images." Uses the current batch, or `ensureBatch()` (a new batch) when there is none or it is purged. Adds up to the remaining room (`Limits::maxFiles()` minus current count): `source = tayon`, `tayon_media_uid`, `original_name` = title + ext, `mime` hint from the extension (`png` → `image/png`, `webp` → `image/webp`, else `image/jpeg`; `ImportFromTayon` sets the probed MIME), `bytes_in`, `width`, `height`, `status = importing`, and dispatches `ImportFromTayon($image->id, $token)`. Sets a notice when the batch is full or only part was added. Touches expiry and totals |
| `refreshState()` | `#[On('tayon-connected')]` and `#[On('tayon-saved')]`. Empty: forces a re-render (the hourly limit depends on the Tayon connection) |

### Settings and editor

| Method | Behaviour |
|--------|-----------|
| `updatedSettings()` | Livewire hook after any `settings.*` change: refused by `settingsLocked()` while busy; otherwise writes the normalized settings to the batch (if one exists) |
| `toggleSize(int $w)` | Refused by `settingsLocked()` while busy. Adds or removes a srcset width, sorts, keeps at most `webimage.max_sizes` (6), saves |
| `saveEdit(string $uuid, string $scope, array $data)` | Ignored when busy. Normalizes `crop`, `adjust`, `overlays`. Scope `all`: sets the batch crop aspect (rect reset to null), adjust and overlays, toast "Applied to all images". Otherwise stores them as the image's `overrides`, toast "Saved for this image" |
| `clearEffects()` | Refused by `settingsLocked()` while busy. Removes batch overlays and resets `adjust` to defaults |
| `resetOverrides(string $uuid)` | Ignored when busy. Sets the image's `overrides` to null ("Use the batch settings again") |

### Presets

`applyPreset(string $key)`, `savePreset()`, `deletePreset(int $id)`: see [PRESETS.md](PRESETS.md). `applyPreset()` is refused by `settingsLocked()` while the batch is busy.

### Convert

`convert()` in order:

1. Clears `notice`. No batch or purged: "Add some images first."
2. `HumanCheck::required()`: dispatches `wi-human-needed` and stops (the browser runs the check, then calls `convert()` again).
3. Saves the normalized settings to the batch.
4. Any image `importing`: "Wait until the Tayon images finish importing."
5. Builds the to-do list with `pendingWork($images, $settings)`.
6. Empty list: "Add some images first." or "Nothing to convert: the images are already converted with these settings."
7. `Limits::remaining()`: if not null and smaller than the list, shows the limit notice (see [../accounts/LIMITS.md](../accounts/LIMITS.md)) and stops. The whole list must fit; no partial conversion.
8. `Limits::hit(count)`, then per image `status = queued`, `settings_hash`, `error = null` and `ProcessImage::dispatch($image->id, $hash)`.
9. Batch: `status = queued`, `submitted_at = now`, `touchExpiry()`, `refreshTotals()`.
10. Not on the batch page: redirect to `route('batches.show', $b)`.

`pendingWork($images, array $settings): array` (protected) returns `[image, hash, kind]` for every image Convert would queue. It skips images without `path_original` or `importing`/`queued`/`processing`. Hash = `sha1(json_encode(effectiveSettings) . '|' . baseName)`. An image that is `done` with outputs is "converted": skipped when its `settings_hash` equals the hash, else kind `changed`. Every other image is kind `new`. `convert()` and `render()` both use it, so the button label matches what Convert does.

`ProcessImage` skips its work if the image's `settings_hash` changed after dispatch ([../image-processing/JOBS.md](../image-processing/JOBS.md)).

## View data

| Variable | Content |
|----------|---------|
| `batch`, `images`, `done` | Current batch, its images with outputs, the images with status `done` |
| `norm` | Normalized settings |
| `busy` | Any image `importing`/`queued`/`processing`, or `pending` without a preview yet |
| `limits` | `max_files`, `max_mb`, `per_hour`, `remaining`, `retention` (minutes), `tayon` |
| `presets`, `userPresets` | `Presets::all()` and the account's presets ordered by name |
| `aspects`, `sizeChoices` | `SettingsSchema::ASPECTS`, `SettingsSchema::SIZE_CHOICES` (320 … 2560) |
| `needsHuman` | `HumanCheck::required()` |
| `work` | `['new' => n, 'changed' => n]`: counts of `pendingWork()` by kind |

## States

| State | Condition | Effect in the view |
|-------|-----------|--------------------|
| Locked | `$batch->isBusy()` (`queued`/`processing`) | No drop zone, Tayon button, Remove all, edit/reset/remove buttons; settings `<fieldset>` and Presets button disabled; convert button shows "Converting…" |
| Purged | `$batch->isPurged()` | Expiry warning with **New batch**; no drop zone, Tayon button, results bar or retention hint; settings disabled; thumbnails replaced by a timer icon |
| Busy (polling) | `$busy` | Root element gets `wire:poll.2s` until previews and conversions finish |
| Has results | `done` not empty and not purged | Results bar (savings, expiry, ZIP, Save to Tayon, New batch); the convert button names what will be converted (below) |

### Convert button

The label comes from `$work` (todo = new + changed), first match wins:

| Condition | Label | Button |
|-----------|-------|--------|
| Locked | "Converting…" (spinner) | disabled |
| Some image `done` and todo = 0 | "All images converted" (`mdi-check-all`) | disabled |
| No image `done` | "Convert to WebP" | enabled (also disabled when there are no images or the batch is purged) |
| Only new | "Convert 1 new image" / "Convert :count new images" (`trans_choice`) | enabled |
| Only changed | "Apply the new settings to 1 image" / "… to :count images" | enabled |
| New and changed | "Convert 1 image" / "Convert :count images" | enabled |

When some image is `done` (not locked, not purged), a hint line follows: "Add images or change a setting to convert again." (nothing to do), ":new new, :changed with changed settings. Images already converted with these settings are skipped." (both kinds), else "Images already converted with these settings are skipped.". The hourly allowance line comes after it.

## Events

| Event | Direction | Purpose |
|-------|-----------|---------|
| `tayon-picked` | TayonPanel → Converter | Items chosen in the Tayon library → `addFromTayon()` |
| `tayon-connected`, `tayon-saved` | TayonPanel → Converter | Re-render (`refreshState()`) |
| `tayon-open` | Browser → TayonPanel | `{ mode: 'pick' }` from "From Tayon" or "Connect Tayon for no limit"; `{ mode: 'save', batch }` from "Save to Tayon" |
| `wi-edit` | Browser window event → editor | Opens `partials/editor` with `{ image, scope: 'image' | 'all' }` |
| `toast` | Converter → layout | Success toasts (`layouts/partials/scripts.blade.php` listens) |
| `wi-human-needed` | Converter → `wiConverter` | Convert needs the human check |

## View structure

`converter.blade.php` root: `x-data="wiConverter({...})"` with `maxFiles`, `maxBytes`, `count`, `locked`, `needsHuman`, `siteKey` (Turnstile site key or null) and translated `texts` (type, size, many, failed, humanLoad, copied). Window drag/drop default is prevented.

| Area | Content |
|------|---------|
| Hero (`$hero`) | Icon, `marketing.home.h1`, `marketing.home.lead` |
| Files card (`col-xl-8`) | Count `n / max_files`; From Tayon; Remove all (`wire:confirm`); drop zone `label.wi-drop` (accepts `.jpg,.jpeg,.png,.webp`), compact once files exist; browser upload list with progress and errors; `$notice`; file grid `.wi-grid` with one `.wi-file--{status}` card per image (`wire:key="img-{uuid}"`); retention hint when empty |
| Results bar | See States |
| Promo | `@include('partials.promo', ['promoKey' => 'home'])` only when `$hero` ([../admin/PROMOS.md](../admin/PROMOS.md)) |
| Settings card (`col-xl-4`) | Presets dropdown; Resize (mode select, W/H or %, "Allow enlarging", fit background none/colour/blur when W and H are set); Crop aspect (all `ASPECTS` except `free`); Quality slider, Lossless, Remove metadata, Max file size KB (hidden when lossless); Extra sizes chips; Overlays and adjustments ("Edit for all images" on the first editable image, Clear); File names (slug/original/custom); Convert button; hourly allowance line; Save preset form (`@auth`) |
| Human-check modal | `.wi-modal` (`x-show="humanOpen"`, `wire:ignore`): "Quick check", Turnstile mounts in `x-ref="human"`, error text, close button calls `cancelHuman()` |
| Includes | `@include('partials.editor')`, `<livewire:tayon-panel :batch-uuid="$batchUuid" />` |
| `@assets` | `plugins/cropperjs/cropper.min.css`, `cropper.min.js`, `js/webimage.js?v={config('app.asset_version')}` (no fallback) |

Text inputs use `wire:model.live.debounce` (500 ms sizes/name/KB, 250 ms quality, 300 ms colour).

## Partials

| Partial | Purpose |
|---------|---------|
| `resources/views/partials/picture-snippet.blade.php` | HTML for "Copy HTML" (`$image`, `$main`, `$extra`); rendered per image into the `copy()` call. See [ABOUT.md](ABOUT.md#copy-html-snippet) |
| `resources/views/partials/editor.blade.php` | Editor modal, `x-data="wiEditor($wire)"` in a `wire:ignore` wrapper, opened by `wi-edit`. Tabs Crop (aspect chips incl. Free, rotate/flip), Adjust (brightness, contrast, saturation, blur, black and white), Overlays (quick overlays and shapes, colour, opacity, direction, soft edge, radius, invert). Save calls `$wire.saveEdit(uuid, scope, result)`. Details in [../image-processing/EDITOR-PREVIEW.md](../image-processing/EDITOR-PREVIEW.md) |

## Browser side (`wiConverter` in `public/js/webimage.js`)

| Function | Behaviour |
|----------|-----------|
| `humanGate()` | Resolves at once unless `needsHuman` and a site key exist. Opens the modal, stores the promise's `reject` as `humanReject`, loads Turnstile with `wiLoadTurnstile()`, renders it with action `upload`, posts the token to `/human-check`. On `ok` closes and resolves; a 403 shows the failure text without looping; other errors reset the widget |
| `addFiles(list)` | Ignored when locked. Runs `humanGate()` if needed, validates each file (type, `maxBytes`, room), calls `$wire.ensureBatch()`, then `pump()` |
| `pump()` / `send(job)` | At most 2 uploads in flight; `XMLHttpRequest` POST to `/b/{batch}/upload` with CSRF. A 409 (busy batch) shows the server's error. A 403 with `human: false` re-opens the gate and retries the file (a cancelled gate is caught); 413 is shown as "too large". `$wire.$refresh()` after uploads |
| `copy(text)` | Clipboard (fallback `execCommand('copy')`), toast "Copied" |
| `cancelHuman()` | Closes the modal, drops queued uploads and rejects the pending `humanGate()` promise (`humanReject`) |
| `init()` | On `wi-human-needed`: run the gate, then `$wire.convert()`; a cancelled gate is caught (`.catch()`) |

See also [../architecture/FRONTEND.md](../architecture/FRONTEND.md).
