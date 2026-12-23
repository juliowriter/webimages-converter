# Editor Live Preview

How the browser editor (`public/js/webimage.js` + `resources/views/partials/editor.blade.php`, with Cropper.js 1.6.2) previews crop, rotate/flip, adjustments and overlays so that they match `ImageProcessor`, the exact formulas both sides share, and how the result reaches `Converter::saveEdit()`. Read this before changing any visual step on either side.

---

## Files

| File | Role |
|------|------|
| `resources/views/partials/editor.blade.php` | Editor markup: one `wire:ignore` root, `x-data="wiEditor($wire)"`, tabs Crop / Adjust / Overlays. Included by `livewire/converter.blade.php`. |
| `public/js/webimage.js` | `wiConverter` (uploader, see [../converter/COMPONENT.md](../converter/COMPONENT.md)), `wiEditor`, `wiOverlaySvg`, `wiOverlayPresets`, `transformImage`, the `ASPECTS` table |
| `public/plugins/cropperjs/cropper.min.js`, `cropper.min.css` | Cropper.js v1.6.2 |
| `public/css/webimage.css` | `.wi-editor*`, `.wi-ov`, `.wi-ov-sel`, `.wi-ov-handle`, `.wi-layer` styles |

The converter view loads the three assets once with Livewire `@assets`: `cropper.min.css`, `cropper.min.js`, `js/webimage.js?v={config('app.asset_version')}` (`ASSET_VERSION`, default `14` in `config/app.php`). There is no build step; bump the asset version to bust browser caches after editing the JS.

## wire:ignore

The editor root is `<div wire:ignore>`. Livewire never morphs it, so the Cropper DOM, the SVG overlay layer and the Alpine state survive every re-render of the converter (which polls while images are busy). The editor talks to the server only through `$wire.saveEdit(...)`; it receives its data as a browser event.

## Opening the editor

Buttons in `converter.blade.php` dispatch the window event `wi-edit`, handled by `x-on:wi-edit.window="open($event.detail)"`:

| Button | Detail |
|--------|--------|
| Crop-rotate icon on a file card (shown when the image has a preview, is not failed, and the batch is not busy or purged) | `{image: $editorData($img), scope: 'image'}` |
| "Edit for all images" (settings panel) | `{image: $editorData($firstEditable)` with `crop = {aspect: batch aspect, rect: null}`, `adjust` and `overlays` from the batch settings, `scope: 'all'}` |

`$editorData($img)`: `uuid`, `name` (original name), `preview` (`route('images.preview')`, the ≤ 1600 px oriented WebP), `width`, `height` (oriented original size), `crop`, `adjust`, `overlays` (from `effectiveSettings()`, so existing overrides load), `custom` (has overrides).

`open(d)` copies these into the Alpine state (overlays are completed with `overlayDefaults(type)`), opens the dialog, locks page scroll (`wi-noscroll`) and calls `build()`. Escape or Cancel calls `close()`, which destroys the Cropper and revokes the object URL.

## build(): rotate/flip, then Cropper

1. `transformImage(preview, rotate, flipH, flipV)` mirrors `ImageProcessor::rotateFlip()`: draws the preview on a canvas sized for the rotation (`swap` width/height at 90/270), `translate(centre)`, `scale(flipH ? -1 : 1, flipV ? -1 : 1)`, `rotate(rotate°)`. Canvas transforms apply to the drawing in reverse order, so the image is rotated first and then flipped, the same as `rotateImage → flopImage → flipImage`. Exports a WebP blob URL (quality 0.92). No transform returns the preview URL unchanged.
2. A new Cropper on the `<img x-ref="img">`:

| Option | Value | Why |
|--------|-------|-----|
| `viewMode` | 1 | crop box stays inside the image |
| `dragMode` | `'none'` | no new boxes by dragging the canvas |
| `autoCropArea` | 1 | the box starts as large as possible (= server centre crop for an aspect) |
| `zoomable`, `movable`, `rotatable`, `scalable` | false | rotation is done by `transformImage`, not Cropper |
| `cropBoxMovable`, `cropBoxResizable` | `scope !== 'all'` | in "all" mode the box only shows the centred aspect |
| `aspectRatio` | `ratio()` | `NaN` for `original`/`free`, else `ASPECTS[aspect]` |
| `ready` | restores `pendingRect` (`rect × naturalWidth/Height`, image scope only), mounts the overlay layer, applies filters, re-applies the tab |
| `cropstart` | aspect `original` → `free` when the user drags |
| `crop` | re-renders the overlays and the size label |

Rotating or flipping (`rotateBy(±90)`, `flip('h'|'v')`) clears `pendingRect` and rebuilds, because a crop rect is a fraction of the **rotated** source. `setAspect('original')` resets the box to the whole image.

`updateInfo()` shows the crop size in original pixels: `cropper.getData(true)` scaled by `original width (swapped for 90/270) / preview naturalWidth`.

### ASPECTS (JS)

```js
original: null, free: NaN, '1:1': 1, '4:3': 4/3, '3:2': 3/2, '16:9': 16/9, '9:16': 9/16, '4:5': 4/5,
og: 1200/630, twitter: 16/9, hero: 16/9, blog: 3/2
```

Must match `SettingsSchema::ASPECTS` ratios (1600/900 = 16/9, 1920/1080 = 16/9, 1200/800 = 3/2). The aspect chips in the editor come from `SettingsSchema::ASPECTS` in Blade; `free` is hidden in scope `all`.

## Adjustments as CSS filters

`filterCss()` builds a CSS `filter` applied to both Cropper images (`.cropper-canvas img` and `.cropper-view-box img`) by `applyFilters()`:

| Setting | CSS | Server (`ImageProcessor::adjust()`) |
|---------|-----|-------------------------------------|
| `brightness` b | `brightness(1 + b/100)` | RGB `× (1 + b/100)` |
| `contrast` c | `contrast(1 + c/100)` | RGB `× k`, `+ qr·0.5·(1 − k)` with `k = 1 + c/100` |
| `saturation` s | `saturate(1 + s/100)` | `modulateImage(100, 100 + s, 100)` |
| `grayscale` | `grayscale(1)` | `modulateImage(100, 0, 100)` |
| `blur` v | `blur(v/1000 × crop-box display width px)` | `blur(max(0.3, v/1000 × image width))` |

**Blur relative to width**: the server blurs after resize, at the output width; the crop box on screen is the output frame at display scale, so `v/1000 × box width` in display pixels is the same blur relative to the frame. CSS `blur()` takes a standard deviation, like Imagick's sigma.

Sliders: brightness/contrast/saturation −100..100, blur 0..30 (same clamps as `SettingsSchema`).

## Overlays: wiOverlaySvg

```js
window.wiOverlaySvg = function (overlays, W, H, selected)   // returns SVG markup for a W×H frame
```

`mountOverlay()` appends a `div.wi-ov` inside `.cropper-crop-box`; `renderOverlay()` fills it with `wiOverlaySvg(overlays, cropBox.width, cropBox.height, selected)`. The overlay frame is the **crop box**, so overlay fractions are fractions of the cropped frame, matching the server's final frame when there is no fill-crop and no padding (see [Known differences](#known-differences)).

Per overlay, with `x = o.x·W`, `y = o.y·H`, `w = o.w·W`, `h = o.h·H`, `min = min(w, h)`, `op = opacity/100`:

| Type | SVG | Server mask |
|------|-----|-------------|
| `full` | full-frame `rect`, `opacity=op` | all white |
| `vignette` | full-frame `rect` filled with a `radialGradient` (`userSpaceOnUse`, centre `W/2, H/2`, `r = √(W² + H²)/2`), stops at t = 0, 0.2, 0.4, 0.6, 0.8, 1 with `stop-opacity = t^1.6` | `radial-gradient:black-white`, `gradient:extent=diagonal`, `EVALUATE_POW 1.6` |
| `gradient` | box `rect` with a `linearGradient` (opacity 0 → 1 towards `direction`: to-bottom `0,0→0,1`, to-top `0,1→0,0`, to-right `0,0→1,0`, to-left `1,0→0,0`), plus a solid `rect` for the band past the end, both in a group with `opacity=op` | `gradient:black-white` rotated per direction + white band past the end |
| `rect`, `rounded` | `rect` (rounded: `rx = ry = min·radius/100`) | `rectangle` / `roundRectangle` with the same radius |
| `square` | `rect` of side `min` centred | same |
| `circle` | `circle r = min/2` centred | same |
| `ellipse` | `ellipse rx = w/2, ry = h/2` | same |
| any shape with `invert` | full-frame `rect` masked by an SVG `<mask>` (white frame, shape in black) | `negateImage()` of the mask |

**Gradient band** (solid colour after the gradient end, same on both sides):

| Direction | Band `x, y, width, height` |
|-----------|----------------------------|
| `to-bottom` | `x, y+h, w, H−y−h` |
| `to-top` | `x, 0, w, y` |
| `to-right` | `x+w, y, W−x−w, h` |
| `to-left` | `0, y, x, h` |

**Feather sigma**: `feather/100 × min(W, H) × 0.25`, as an SVG `feGaussianBlur stdDeviation` (filter region −50 %..200 %) on the shape; the server uses the same formula with a minimum of 0.5 (`ImageProcessor::blur()` on the mask).

**Vignette**: the server's radial gradient with diagonal extent reaches white exactly at the corners, at radius half the diagonal; raising it to the power 1.6 keeps the centre clearer. The SVG reproduces this with six stops whose opacity is `t^1.6`.

### Editing overlays

| Action | Code |
|--------|------|
| Quick presets (`wiOverlayPresets`) | `darken` (full 40 %), `bottom` (gradient y 0.4 h 0.6, 80 %), `top` (gradient h 0.5 to-top, 70 %), `left` (gradient w 0.65 to-left, 75 %), `box` (rounded 0.08/0.58/0.84/0.32, 55 %, radius 10), `spot` (circle, invert, feather 25, 60 %), `vignette` (60 %) |
| Shape buttons | `rect`, `square`, `circle`, `ellipse`, `rounded` with default boxes |
| Limit | 5 overlays (`overlays.length >= 5` disables the buttons; server `max_overlays` = 5) |
| Select / move / resize | Overlays tab only (`setTab('overlays')` disables Cropper). `pointerDown` on a shape selects it and starts a move; on the round handle (`data-handle`, bottom-right) starts a resize. `pointerMove` clamps `x ∈ [0, 1−w]`, `y ∈ [0, 1−h]`, `w ∈ [0.02, 1−x]`, `h ∈ [0.02, 1−y]`. `full` and `vignette` cannot be moved. |
| Per-layer controls | type select, colour, move up, remove, opacity 0..100; `direction` for gradients; soft edge 0..50, corner radius 0..50 (rounded) and invert for shapes other than full/vignette/gradient |

## Saving: result() → Converter::saveEdit()

`result()` returns:

```js
{
  crop:     {aspect, rect},          // rect = fractions of the rotated preview, or null
  adjust:   {brightness, contrast, saturation, blur, grayscale, rotate, flip_h, flip_v},
  overlays: [ {type, x, y, w, h, color, opacity, feather, invert, radius, direction}, ... ]
}
```

- `rect` = `cropper.getData()` divided by the preview's natural size; null when `aspect` is `original`, in scope `all`, or when the box covers the whole image (`x, y < 0.001`, `w, h > 0.999`).
- `free` without a rect becomes `original`; in scope `all`, `free` becomes `original`.

`save()` awaits `$wire.saveEdit(img.uuid, scope, result())`, then closes.

### Converter methods

All in `app/Livewire/Converter.php`; each returns early when the batch is missing or busy (`clearEffects()` has no busy check; the settings fieldset is disabled while busy).

| Method | Behaviour |
|--------|-----------|
| `saveEdit(string $uuid, string $scope, array $data)` | Normalizes `{crop, adjust, overlays}` from `$data` with `SettingsSchema::normalize()`. Scope `all`: batch `settings.crop = {aspect, rect: null}`, `settings.adjust`, `settings.overlays`, saved by `updatedSettings()`, toast "Applied to all images". Scope `image`: `images.overrides = {crop, adjust, overlays}` (complete sections), toast "Saved for this image". |
| `clearEffects()` | Batch `overlays = []` and `adjust` = defaults (rotate and flips included), saved. Per-image overrides are kept. |
| `resetOverrides(string $uuid)` | `images.overrides = null` for that image: it follows the batch settings again. |

Images with overrides keep their own crop, adjustments and overlays when "Apply to all" changes the batch; only `resetOverrides()` brings them back. The merge rules are in [SETTINGS.md](SETTINGS.md#merge-and-per-image-overrides).

## Keeping the two sides in sync

When changing `ImageProcessor`, check the matching JS, and the reverse:

| Server | Browser |
|--------|---------|
| `rotateFlip()` order rotate → flop → flip | `transformImage()` |
| `crop()` rect fractions of the rotated source | `result()` / `ready` (`pendingRect`) |
| `SettingsSchema::ASPECTS` ratios | `ASPECTS` in `webimage.js` |
| `adjust()` formulas | `filterCss()` |
| `blur` = `v/1000 × width` | `blur(v/1000 × box width px)` |
| `mask()` shapes, radius `min·radius/100` | `wiOverlaySvg()` `shape()` |
| gradient band after the end | `a` table in `wiOverlaySvg()` |
| vignette diagonal extent, `POW 1.6` | `radialGradient r = √(W²+H²)/2`, `t^1.6` stops |
| feather `feather/100 × min(W,H) × 0.25` | `feGaussianBlur stdDeviation` |
| `max_overlays` 5, clamps in `SettingsSchema` | `>= 5` checks and slider ranges in `editor.blade.php` |

### Known differences

| Case | Server | Preview |
|------|--------|---------|
| `resize.mode = fill` | overlays use the frame after the fill-crop to the box ratio | crop-box frame before that crop |
| `fit` with a background (`pad()`) | overlays and their fractions cover the padded canvas | crop-box frame without padding |
| `gradient` with `feather > 0` (possible after switching a feathered shape's type to gradient) | the gradient mask is blurred | no blur on gradients |
| saturation | HSL `modulate` | CSS `saturate()` matrix; close, not identical |
| `scope: 'all'` | crop box centred on each image | shown on the first editable image only |
