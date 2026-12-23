# Conversion Settings

`app/Services/SettingsSchema.php`, the single source of truth for conversion settings: every key with its type, default, clamp and meaning, the constants, the public methods, per-image overrides and the settings hash. Read this before adding a setting or reading settings anywhere.

---

## Rules

- Everything that comes from the browser (batch settings, editor output, presets) goes through `SettingsSchema::normalize()`, which clamps every value, fixes invalid ones to defaults and **drops unknown keys**. `ImageProcessor::process()` normalizes again, so it can trust its input.
- `normalize()` always returns the full shape; stored JSON (`batches.settings`, `presets.settings`, `images.overrides` sections) is normalized.
- Fractions (`crop.rect`, overlay boxes) are 0..1, rounded to 6 decimals. Crop is relative to the source after auto-orient and rotate/flip; overlays to the final frame.
- Adding a setting: add it to `defaults()`, clamp it in `normalize()`, use it in `ImageProcessor`, mirror it in `public/js/webimage.js` if it is visual, add it to the settings panel or editor, and add a case to `tests/Unit/SettingsSchemaTest.php`.

## Constants

| Constant | Value |
|----------|-------|
| `RESIZE_MODES` | `none`, `width`, `height`, `fit`, `fill`, `exact`, `percent` |
| `OVERLAY_TYPES` | `full`, `rect`, `square`, `rounded`, `circle`, `ellipse`, `gradient`, `vignette` |
| `GRADIENT_DIRECTIONS` | `to-bottom`, `to-top`, `to-left`, `to-right` |
| `SIZE_CHOICES` | `320, 480, 640, 768, 1024, 1280, 1440, 1920, 2560` (chips in the settings panel) |

### ASPECTS

`key => [w, h, label, suggested output width or null]`. The ratio is `w / h`; `free` and `original` have none. Labels are passed through `__()` in the views.

| Key | Ratio | Label | Suggested width |
|-----|-------|-------|-----------------|
| `free` | none | Free | |
| `original` | none | Original | |
| `1:1` | 1 | 1:1 Square | |
| `4:3` | 4/3 | 4:3 | |
| `3:2` | 3/2 | 3:2 | |
| `16:9` | 16/9 | 16:9 | |
| `9:16` | 9/16 | 9:16 Story | |
| `4:5` | 4/5 | 4:5 Portrait | |
| `og` | 1200/630 | Open Graph 1200×630 | 1200 |
| `twitter` | 1600/900 | X / Twitter 1600×900 | 1600 |
| `hero` | 1920/1080 | Hero 1920×1080 | 1920 |
| `blog` | 1200/800 | Blog 1200×800 | 1200 |

A suggested width turns `resize.mode = none` into `width` with that width inside `ImageProcessor::resize()` (no upscale unless `resize.upscale`). The same ratios are duplicated in the `ASPECTS` object of `public/js/webimage.js`; keep both in sync.

---

## Settings keys

Defaults come from `defaults()`; clamps from `normalize()`. Helpers: `int(v, min, max, default)` rounds numeric input and clamps it, non-numeric gives `default` (or the clamp of 0); `bool()` is `FILTER_VALIDATE_BOOLEAN`; `color()` accepts only `#rrggbb` (lowercased); `dim()` gives null for empty/≤0, else `1..max_output_side` (8000).

### resize

| Key | Type | Default | Normalization | Meaning |
|-----|------|---------|---------------|---------|
| `mode` | string | `none` | one of `RESIZE_MODES`, else `none` | see the resize table in [PIPELINE.md](PIPELINE.md#5-resize--sharpen) |
| `width` | ?int | null | `dim()`: 1..8000 or null | target width |
| `height` | ?int | null | `dim()`: 1..8000 or null | target height |
| `percent` | int | 100 | 1..400, default 100 | scale for `percent` |
| `upscale` | bool | false | `bool()` | allow enlarging (all modes except `exact`) |

A mode without the dimensions it needs falls back to `none`: `width` needs width, `height` needs height, `fit` needs width **or** height, `fill` and `exact` need both.

### crop

| Key | Type | Default | Normalization | Meaning |
|-----|------|---------|---------------|---------|
| `aspect` | string | `original` | a key of `ASPECTS`, else `original` | centre crop to the ratio; also the editor's aspect lock |
| `rect` | ?object | null | `rect()`: needs `w` and `h`; `x, y, w, h` clamped to 0..1, `w ≤ 1−x`, `h ≤ 1−y`; null if `w` or `h` < 0.001 | exact crop (fractions of the rotated source); wins over `aspect` |

### output

| Key | Type | Default | Normalization | Meaning |
|-----|------|---------|---------------|---------|
| `quality` | int | 80 | 1..100, default 80 | WebP quality (start of the target search) |
| `lossless` | bool | false | `bool()` | lossless WebP; quality and target ignored |
| `strip` | bool | true | `bool()` | remove metadata (EXIF, GPS, ICC) |
| `target_kb` | ?int | null | null if empty, null or ≤ 0, else 5..20000 | maximum file size of the main output in KB |

### sizes

`int[]`, default `[]`. Cast to int, kept if `16 ≤ w ≤ max_output_side` (8000), de-duplicated, sorted ascending, at most `max_sizes` (6). Extra srcset widths; widths ≥ the main output are skipped at encode time. The panel toggles them with `Converter::toggleSize()`.

### overlays

`array` of overlay objects, default `[]`. At most `max_overlays` (5) entries are read (`array_slice` before cleaning); non-arrays and unknown types are dropped. Each is normalized by `overlay()`.

| Key | Type | Default (`overlayDefaults()`) | Normalization | Meaning |
|-----|------|-------------------------------|---------------|---------|
| `type` | string | `full` | one of `OVERLAY_TYPES`, else the overlay is dropped | mask shape |
| `x`, `y`, `w`, `h` | float | 0, 0, 1, 1 | `rect()`; `full` and `vignette` always 0, 0, 1, 1; an invalid box becomes the full frame | box, fractions of the final frame |
| `color` | string | `#000000` | `#rrggbb` | overlay colour |
| `opacity` | int | 40 | 0..100, default 40 | strength; 0 skips the overlay |
| `feather` | int | 0 | 0..50 | soft edge: blur sigma `feather/100 · min(W,H) · 0.25`; ignored for `full` and `vignette` |
| `invert` | bool | false | forced false for `full`, `gradient`, `vignette` | cover everything outside the shape |
| `radius` | int | 12 | 0..50 | `rounded` corner radius, percent of `min(w, h)` |
| `direction` | string | `to-bottom` | one of `GRADIENT_DIRECTIONS` | `gradient`: the side where the colour is strongest |

All keys are always present, whatever the type.

### adjust

| Key | Type | Default | Normalization | Meaning |
|-----|------|---------|---------------|---------|
| `brightness` | int | 0 | −100..100 | multiply RGB by `1 + v/100` |
| `contrast` | int | 0 | −100..100 | contrast `1 + v/100` around mid-grey |
| `saturation` | int | 0 | −100..100 | `modulate` saturation `100 + v` |
| `grayscale` | bool | false | `bool()` | black and white |
| `blur` | int | 0 | 0..30 | blur sigma `v/1000 · width` |
| `rotate` | int | 0 | 0, 90, 180 or 270, else 0 | clockwise rotation, before crop |
| `flip_h` | bool | false | `bool()` | mirror left-right, after rotate |
| `flip_v` | bool | false | `bool()` | mirror top-bottom, after rotate |

### background

| Key | Type | Default | Normalization | Meaning |
|-----|------|---------|---------------|---------|
| `mode` | string | `none` | `none`, `color` or `blur` | fill for the empty space in `fit` with both width and height |
| `color` | string | `#ffffff` | `#rrggbb`, else `#ffffff` | fill colour for `color` |

### naming

| Key | Type | Default | Normalization | Meaning |
|-----|------|---------|---------------|---------|
| `mode` | string | `slug` | `slug`, `original` or `custom` | how `Image::baseName()` builds the file name |
| `custom` | string | `''` | trimmed, max 80 chars | the custom base name; `-1`, `-2`… added for batches of several files |

`Image::baseName()` rules are in [../database/MODELS.md](../database/MODELS.md#image).

---

## Methods

| Method | Behaviour |
|--------|-----------|
| `defaults(): array` | The full default settings (above). Also the initial `batches.settings` (`Batch::creating`). |
| `overlayDefaults(string $type = 'full'): array` | Default overlay of a type: box 0,0,1,1, `#000000`, opacity 40, feather 0, invert false, radius 12, `to-bottom`. Used by `App\Support\Presets`. |
| `normalize(?array $in): array` | Clamp and complete any input (null or garbage gives the defaults). |
| `overlay(array $ov): ?array` | Normalize one overlay, null for an unknown type. |
| `merge(array $base, ?array $overrides): array` | Batch settings + per-image overrides, see below. |
| `aspectRatio(string $aspect): ?float` | `w / h` of an `ASPECTS` key, null for `free`, `original` or an unknown key. Used by `ImageProcessor::crop()`. |
| `summary(array $s): array` | Short labels for result cards and admin, e.g. `Width 1200 px`, `Fit 800×∞`, `Crop 16:9` / `Crop custom`, `Quality 80` / `Lossless`, `≤ 300 KB`, `2 overlays`, `3 extra sizes` (all translated). Expects normalized input. |

### merge() and per-image overrides

```php
public static function merge(array $base, ?array $overrides): array
```

1. `normalize($base)`.
2. For each of `crop`, `adjust`, `resize`, `output`, `background`, `naming` present in the overrides as an array: `array_merge` over the base section (override keys win).
3. If the overrides contain `overlays` (even `[]`), they **replace** the batch overlays.
4. `normalize()` the result.

`Image::effectiveSettings()` calls `merge(batch settings, images.overrides)`. The editor saves complete `crop`, `adjust` and `overlays` sections for one image (`Converter::saveEdit()` with scope `image`), so an image with overrides ignores later batch changes to those three sections until `Converter::resetOverrides()` clears them; batch `resize`, `output`, `sizes`, `background` and `naming` still apply to it. `merge()` also supports `resize`, `output`, `background` and `naming` overrides, which the UI does not write.

### settings_hash

`Converter::convert()` computes, per image:

```php
$hash = sha1(json_encode($image->effectiveSettings($settings)).'|'.$image->baseName($image->effectiveSettings($settings)));
```

- An image that is `done`, has outputs and the same hash is skipped ("Nothing to convert: the images are already converted with these settings.").
- Otherwise the image is set to `queued` with the new hash and `ProcessImage($image->id, $hash)` is dispatched.
- `ProcessImage` returns without work when `images.settings_hash` no longer equals the hash it was dispatched with (see [JOBS.md](JOBS.md)).

The file name is part of the hash, so renaming (naming mode, custom name, or a change of the batch file count in `custom` mode) re-converts.

## Where settings are edited

| UI | Component | Writes |
|----|-----------|--------|
| Settings panel (`livewire/converter.blade.php`): resize mode, W/H/percent, upscale, fit background, crop aspect (no `free`), quality, lossless, strip, max file size, srcset chips, naming | `wire:model.live="settings.*"` → `Converter::updatedSettings()` | `batches.settings` (normalized) |
| Editor, scope `all` | `Converter::saveEdit($uuid, 'all', $data)` | batch `crop` (`{aspect, rect: null}`), `adjust`, `overlays` |
| Editor, scope `image` | `Converter::saveEdit($uuid, 'image', $data)` | `images.overrides` |
| Clear effects | `Converter::clearEffects()` | batch `overlays = []`, `adjust` = defaults (also resets rotate and flips) |
| Presets | `Converter::applyPreset()` / `savePreset()` | replaces batch settings / saves to `presets` with `crop.rect = null` |

The panel's raw `$settings` property may hold unnormalized values while typing; the view renders from `$norm = normalize($settings)`. See [../converter/COMPONENT.md](../converter/COMPONENT.md) and [../converter/PRESETS.md](../converter/PRESETS.md).
