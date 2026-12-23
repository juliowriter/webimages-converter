# ImageProcessor Pipeline

`app/Services/ImageProcessor.php` method by method, in pipeline order, with the exact Imagick calls and numbers. Read this before changing any processing step; every visual step has a twin in `public/js/webimage.js` ([EDITOR-PREVIEW.md](EDITOR-PREVIEW.md)).

---

## Construction and limits

```php
public function __construct(
    protected int $maxSide = 12000,
    protected int $maxPixels = 50_000_000,
    protected int $memoryLimit = 256 * 1024 * 1024,
    protected int $mapLimit = 512 * 1024 * 1024,
    protected ?string $srgbProfile = null,   // defaults to resources/icc/srgb.icc
)
public static function fromConfig(): static   // max_side, max_pixels, imagick_memory, imagick_map from config/webimage.php
```

The container binds `ImageProcessor::class` to `fromConfig()` (`AppServiceProvider`). Tests use `new ImageProcessor` with the defaults.

## Public API

| Method | Used by | Returns |
|--------|---------|---------|
| `probe(string $path): array` | `UploadController`, `ImportFromTayon`, and first in `preview()` / `process()` | `[width, height, mime]` |
| `preview(string $src, string $dest, int $maxSide = 1600): array` | `MakePreview` | `[width, height]` of the preview |
| `process(string $src, array $settings, string $outDir, string $baseName): array` | `ProcessImage` | list of outputs (see [Output records](#output-records)) |

All three throw `ImageProcessingException` with a translated, user-facing message.

## Pipeline order in `process()`

```
normalize settings → probe → read (limits, sRGB, auto-orient)
→ rotateFlip → crop → resize (+ unsharp if shrunk > 10 %)
→ adjust → pad → overlay × n → strip → encodeWithTarget (main)
→ srcset widths (resize + unsharp + encode at the main quality)
```

`process()` first runs `SettingsSchema::normalize($settings)` itself, so it never trusts its input. Any `ImagickException` inside the steps becomes `ImageProcessingException(__('The image could not be processed.'))` with the original as `previous`; the image is always `clear()`ed in `finally`.

---

## 1. probe(): guard without decoding

| Check | Result on failure |
|-------|-------------------|
| `@getimagesize($path)` returns data | `This file is not a valid image.` |
| type is `IMAGETYPE_JPEG`, `IMAGETYPE_PNG` or `IMAGETYPE_WEBP` | `Only JPG, PNG and WebP images are supported.` |
| `1 ≤ w, h ≤ maxSide` and `w × h ≤ maxPixels` | `This image is too large (max :side px per side and :mp megapixels).` |

For JPEG, `exif_read_data($path, 'IFD0')` is read; orientation 5, 6, 7 or 8 swaps width and height, so the stored `images.width/height` are the displayed size. The type comes from the header, never from the extension or the client MIME.

## 2. read(): decode, resource limits, colour, orientation

Called by `preview()` and `process()`.

1. **Resource limits** (static, per process, set on every read): `RESOURCETYPE_MEMORY = memoryLimit`, `RESOURCETYPE_MAP = mapLimit`, `RESOURCETYPE_WIDTH` and `RESOURCETYPE_HEIGHT = maxSide`.
2. `readImage($src.'[0]')`: only the first frame (animated WebP becomes a still).
3. `setImageBackgroundColor('transparent')`.
4. **sRGB / ICC**:
   - if the image has an embedded ICC profile and `srgbProfile` exists: `profileImage('icc', srgb.icc)` converts it to sRGB (Adobe RGB, Display P3, CMYK with profile…);
   - else if the colourspace is CMYK: `transformImageColorspace(COLORSPACE_SRGB)`;
   - then, if the colourspace is GRAY: `transformImageColorspace(COLORSPACE_SRGB)` (so colour overlays work on grayscale sources).
5. `autoOrient()` applies the EXIF orientation, then `setImagePage(0, 0, 0, 0)` resets the virtual canvas.

An `ImagickException` here becomes `The image could not be read. It may be damaged.`

## 3. rotateFlip()

Input: `adjust.rotate` (0/90/180/270, clockwise), `adjust.flip_h`, `adjust.flip_v`.

| Setting | Call |
|---------|------|
| `rotate` ≠ 0 | `rotateImage(transparent, rotate)` then `setImagePage(0,0,0,0)` |
| `flip_h` | `flopImage()` (mirror left-right) |
| `flip_v` | `flipImage()` (mirror top-bottom) |

Order is rotate, then flop, then flip. The editor's `transformImage()` uses the same order.

## 4. crop(): fractions of the rotated source

`W`, `H` are the size after rotate/flip.

| Case | Box |
|------|-----|
| `crop.rect` set | `x = round(rect.x·W)`, `y = round(rect.y·H)`, `w = max(1, min(W−x, round(rect.w·W)))`, `h` likewise. The rect wins over the aspect. |
| no rect, `SettingsSchema::aspectRatio(aspect)` not null | centre crop to the ratio: if `W/H > ratio` keep full height, `w = round(H·ratio)`; else keep full width, `h = round(W/ratio)`; `x = intdiv(W−w, 2)`, `y = intdiv(H−h, 2)` |
| `original` or `free` without rect | nothing |

Skipped when the box equals the whole image; otherwise `cropImage()` + `setImagePage(0,0,0,0)`.

## 5. resize() + sharpen

`w0`, `h0` are the size after crop. `cap(k) = upscale ? k : min(1, k)`.

**Size presets**: when `resize.mode` is `none` and `crop.aspect` has a suggested width (`ASPECTS[aspect][3]`: `og` 1200, `twitter` 1600, `hero` 1920, `blog` 1200), the mode becomes `width` with that width.

| Mode | Scale factor / action |
|------|-----------------------|
| `none` | nothing |
| `width` | `k = cap(width / w0)` |
| `height` | `k = cap(height / h0)` |
| `percent` | `k = cap(percent / 100)` |
| `fit` | `k = cap(min(width/w0 or ∞, height/h0 or ∞))`: fits inside the box, either side may be empty |
| `fill` | `k = max(width/w0, height/h0)`. If `k > 1` and no upscale: only `cropToRatio(width/height)` (keeps pixels). Else `scale(round(w0·k), round(h0·k))` then centre `cropToRatio(ratio, width, height)` to the exact box. |
| `exact` | `scale(width, height)`: may distort; ignores `upscale` |

For width/height/percent/fit, scaling happens only when `|k − 1| > 0.0001`, to `max(1, round(w0·k)) × max(1, round(h0·k))`.

`scale()` uses `resizeImage(w, h, FILTER_LANCZOS, 1)` and is a no-op at the same size. `cropToRatio()` computes a centred box (from the ratio, or the given `w`/`h` clamped to the image) and crops only when it differs.

**Sharpen**: back in `process()`, if the width after resize is below 90 % of the width before it, `unsharpMaskImage(0, 0.6, 0.5, 0.02)` restores detail lost by downscaling.

## 6. adjust(): mirrors the CSS filters

Applied on the RGB channels only (alpha untouched). `qr` is the quantum range.

| Setting (range) | Imagick | CSS twin in the editor |
|-----------------|---------|------------------------|
| `brightness` (−100..100) | `evaluateImage(MULTIPLY, 1 + b/100)` | `brightness(1 + b/100)` |
| `contrast` (−100..100) | `c = 1 + v/100`; `MULTIPLY c`, then `ADD qr·0.5·(1 − c)` (pivot at mid-grey) | `contrast(1 + v/100)` |
| `saturation` (−100..100) | `modulateImage(100, 100 + s, 100)` | `saturate(1 + s/100)` |
| `grayscale` | `modulateImage(100, 0, 100)` | `grayscale(1)` |
| `blur` (0..30) | `blur(max(0.3, blur/1000 · width))` | `blur(blur/1000 · crop-box width px)` |

Adjustments run after resize, so blur is relative to the output width and they never touch the padding added next.

## 7. pad(): fit with a background

Runs only when `resize.mode = fit`, `background.mode` is not `none`, and both `resize.width` and `resize.height` are set; skipped when the image already is exactly `W × H`.

| `background.mode` | Canvas |
|-------------------|--------|
| `color` | `newImage(W, H, background.color)` as PNG |
| `blur` | clone of the image → `cropThumbnailImage()` to at most 160 px on the long side (min 8 px per side, `k = min(1, 160 / max(W,H))`) → `gaussianBlurImage(0, 4)` → `resizeImage(W, H, FILTER_TRIANGLE)` → RGB `× 0.85` (slightly darker) |

The image is composited `OVER` at the centre (`intdiv(W−w, 2)`, `intdiv(H−h, 2)`) and the canvas replaces the image (`clear()` + `addImage()`). Blurring a 160 px thumbnail and upscaling it costs milliseconds; a large-sigma blur at full size takes minutes.

## 8. overlay() and mask(): mask → colour layer → ATOP

Each normalized overlay (max 5, in order) runs on the current frame `W × H`, which includes any padding:

1. Skip when `opacity ≤ 0`.
2. `mask($ov, W, H)` builds a grayscale mask: white = colour fully applied, black = untouched.
3. A layer `newImage(W, H, color)` gets `ALPHACHANNEL_SET`, then `compositeImage($mask, COPYOPACITY)` makes the mask its alpha.
4. Opacity below 100: alpha `× opacity/100` (`EVALUATE_MULTIPLY` on `CHANNEL_ALPHA`).
5. `compositeImage($layer, COMPOSITE_ATOP)`: the layer only lands where the image is opaque, so transparent PNG areas stay transparent (`test_transparency_is_kept_and_overlays_do_not_paint_it`).

Box in pixels: `x = ov.x·W`, `y = ov.y·H`, `w = ov.w·W`, `h = ov.h·H`; `cx`, `cy` its centre, `min = min(w, h)`.

| Type | Mask |
|------|------|
| `full` | all white |
| `vignette` | `setOption('gradient:extent', 'diagonal')`, `newPseudoImage(W, H, 'radial-gradient:black-white')` (black centre, white at the corners, radius = half the diagonal), then `evaluateImage(EVALUATE_POW, 1.6)` to keep the centre clearer |
| `gradient` | black canvas; a `gradient:black-white` (top black → bottom white) of the box size is rotated per `direction` and copied at `(x, y)`; then the band **past the gradient end** is filled white so the colour stays solid there (see table below) |
| `rect` | white rectangle `(x, y)–(x+w−1, y+h−1)` |
| `square` | white square of side `min` centred on `(cx, cy)` |
| `circle` | white circle of radius `min/2` at the centre |
| `ellipse` | white ellipse with radii `w/2`, `h/2` |
| `rounded` | white `roundRectangle` of the box with corner radius `min · radius/100` |

| `direction` | Gradient image (w × h, rotation) | Solid band after the end |
|-------------|----------------------------------|--------------------------|
| `to-bottom` (default) | `w × h`, 0° | `x..x+w`, `y+h..H` |
| `to-top` | `w × h`, 180° | `x..x+w`, `0..y` |
| `to-right` | `h × w`, −90° | `x+w..W`, `y..y+h` |
| `to-left` | `h × w`, 90° | `0..x`, `y..y+h` |

After drawing: PNG format, `ALPHACHANNEL_OFF`, `COLORSPACE_GRAY`, then

- **feather** (not for `full` or `vignette`): `blur(mask, max(0.5, feather/100 · min(W, H) · 0.25))`;
- **invert** (`negateImage(false)`): the colour covers everything outside the shape. `SettingsSchema` forces `invert = false` for `full`, `gradient` and `vignette`.

Feather applies to `gradient` masks too when `feather > 0`; the editor hides the slider for gradients and its SVG preview ignores feather on them.

## 9. blur(): fast Gaussian for any sigma

```php
protected function blur(Imagick $im, float $sigma): void
```

| Sigma | Method |
|-------|--------|
| `≤ 6` | `gaussianBlurImage(0, sigma)` |
| `> 6` | `k = 6 / sigma`; shrink to `max(2, round(w·k)) × max(2, round(h·k))` (`FILTER_TRIANGLE`), `gaussianBlurImage(0, 6)`, scale back to `w × h` (`FILTER_TRIANGLE`) |

Used by `adjust()` (image blur) and `mask()` (feather). A sigma of 90 at full size takes minutes; this takes milliseconds and looks the same.

## 10. strip

`output.strip` (default true) runs `stripImage()`: removes EXIF (including GPS), XMP, comments and the ICC profile. The pixels are already sRGB, so no profile is needed. `test_metadata_is_stripped_by_default` checks that a comment does not survive.

## 11. Encoding

### encode()

```php
protected function encode(Imagick $im, array $o, ?int $quality, int $method = 6): string
```

Encodes a clone: `setImageFormat('webp')`, `webp:method = $method`.

| Mode | Options |
|------|---------|
| lossless (`output.lossless` or `quality === null`) | `webp:lossless=true`, compression quality 100 |
| lossy | `webp:lossless=false`, compression quality `$quality`, `webp:alpha-quality=100` (alpha is never degraded) |

### encodeWithTarget(): target-size binary search

1. Lossless: encode once, quality `null`.
2. Encode at `output.quality` (method 6). If there is no `target_kb`, or the blob is `≤ target_kb · 1024` bytes, use it.
3. Otherwise binary search the highest quality in `[5, quality − 1]` whose blob fits, encoding with the faster `webp:method=4` during the search. `best` starts at 5, so a target that cannot be met yields quality 5.
4. Re-encode at `best` with method 6. Returns `[blob, best]`.

The main output is written as `{baseName}.webp` and its quality is stored in `outputs.quality`.

## 12. srcset widths

For each width in `settings.sizes` (sorted ascending, max 6):

- skipped when `width ≥` the main output width (no upscaled copies);
- clone the final image → `resizeImage(w, round(H · w / W), FILTER_LANCZOS)` → `unsharpMaskImage(0, 0.5, 0.4, 0.02)` → `encode()` at the **main output's final quality** (null = lossless), method 6;
- written as `{baseName}-{w}w.webp`, `is_main = false`.

The copies are made from the fully processed frame, so overlays and padding scale with them. The target size applies to the main file only; smaller copies are naturally smaller.

### Output records

`write()` saves the blob and returns, per file:

```php
['path' => '{outDir}/{filename}', 'filename' => 'name.webp', 'width' => int, 'height' => int,
 'bytes' => int, 'quality' => ?int, 'is_main' => bool]
```

The main output is first. `ProcessImage` stores `filename` in both `outputs.path` and `outputs.filename` (the path is relative to `Image::outDir()`).

## preview()

```php
public function preview(string $src, string $dest, int $maxSide = 1600): array
```

1. `probe()` then `read()` (sRGB, auto-orient; no rotate/flip/crop: the editor applies those itself).
2. If the image is more than `2 · maxSide` on its long side, `sampleImage()` (nearest neighbour, fast) down to `2 · maxSide`.
3. `thumbnailImage(maxSide, maxSide, true)` (fit, filtered).
4. `stripImage()`, WebP quality 82, `webp:method=4`, write `dest`; returns `[width, height]`.

## ImageProcessingException

`app/Services/ImageProcessingException.php`: `class ImageProcessingException extends RuntimeException {}`. Its message is always translated and safe for users; jobs copy it into `images.error`. `ProcessImage` also logs `previous` (the raw Imagick error) with `Log::warning('webimage: processing failed', …)`.

| Message | Thrown by |
|---------|-----------|
| `This file is not a valid image.` | `probe()` |
| `Only JPG, PNG and WebP images are supported.` | `probe()` |
| `This image is too large (max :side px per side and :mp megapixels).` | `probe()` |
| `The image could not be read. It may be damaged.` | `read()` |
| `The image could not be processed.` | `process()` (any `ImagickException` in the steps) |

## Tests

`tests/Unit/ImageProcessorTest.php` builds its fixtures with Imagick in a temp dir and covers: default JPG → WebP (size kept, quality 80, RIFF/WEBP header), every resize mode and upscale, fit with colour background, crop presets/rect/rotation, EXIF orientation, srcset skipping widths ≥ the image, transparency with overlays and lossless, overlay shapes/invert/gradient pixel values, adjustments, target size lowering quality, metadata strip, invalid/oversized/too-many-pixel files. See [../testing/TESTING.md](../testing/TESTING.md).
