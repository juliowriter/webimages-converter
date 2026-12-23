<?php

namespace App\Services;

use Imagick;
use ImagickDraw;
use ImagickPixel;

/**
 * Turns one JPG/PNG/WebP into WebP outputs following normalized settings (see SettingsSchema).
 *
 * Pipeline: guard → read → sRGB → EXIF orientation → rotate/flip → crop → resize (+sharpen)
 *           → adjustments → background pad → overlays → strip → encode (main + srcset widths).
 *
 * No Laravel dependencies besides the options passed in, so it is easy to test in isolation.
 */
class ImageProcessor
{
    public function __construct(
        protected int $maxSide = 12000,
        protected int $maxPixels = 50_000_000,
        protected int $memoryLimit = 256 * 1024 * 1024,
        protected int $mapLimit = 512 * 1024 * 1024,
        protected ?string $srgbProfile = null,
    ) {
        $this->srgbProfile ??= dirname(__DIR__, 2).'/resources/icc/srgb.icc';
    }

    public static function fromConfig(): static
    {
        return new static(
            (int) config('webimage.max_side'),
            (int) config('webimage.max_pixels'),
            (int) config('webimage.imagick_memory'),
            (int) config('webimage.imagick_map'),
        );
    }

    /**
     * Cheap header check (no decoding). Returns [width, height, mime] with width/height as displayed
     * (EXIF orientation applied).
     *
     * @throws ImageProcessingException
     */
    public function probe(string $path): array
    {
        $info = @getimagesize($path);
        if (! $info) {
            throw new ImageProcessingException(__('This file is not a valid image.'));
        }
        [$w, $h, $type] = $info;
        $mime = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'][$type] ?? null;
        if (! $mime) {
            throw new ImageProcessingException(__('Only JPG, PNG and WebP images are supported.'));
        }
        if ($w < 1 || $h < 1 || $w > $this->maxSide || $h > $this->maxSide || $w * $h > $this->maxPixels) {
            throw new ImageProcessingException(__('This image is too large (max :side px per side and :mp megapixels).', [
                'side' => number_format($this->maxSide), 'mp' => (int) ($this->maxPixels / 1_000_000),
            ]));
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path, 'IFD0');
            if (in_array((int) ($exif['Orientation'] ?? 1), [5, 6, 7, 8], true)) {
                [$w, $h] = [$h, $w];
            }
        }

        return [$w, $h, $mime];
    }

    /** A small, oriented preview (WebP) for the editor. Returns [width, height]. */
    public function preview(string $src, string $dest, int $maxSide = 1600): array
    {
        $this->probe($src);
        $im = $this->read($src);
        // a fast nearest-neighbour step first, so the filtered thumbnail works on ~2× the target
        $k = (2 * $maxSide) / max($im->getImageWidth(), $im->getImageHeight());
        if ($k < 1) {
            $im->sampleImage((int) max(1, round($im->getImageWidth() * $k)), (int) max(1, round($im->getImageHeight() * $k)));
        }
        $im->thumbnailImage($maxSide, $maxSide, true);
        $im->stripImage();
        $im->setImageFormat('webp');
        $im->setImageCompressionQuality(82);
        $im->setOption('webp:method', '4');
        file_put_contents($dest, $im->getImageBlob());
        $dims = [$im->getImageWidth(), $im->getImageHeight()];
        $im->clear();

        return $dims;
    }

    /**
     * @return array<int, array{path:string, filename:string, width:int, height:int, bytes:int, quality:?int, is_main:bool}>
     *
     * @throws ImageProcessingException
     */
    public function process(string $src, array $settings, string $outDir, string $baseName): array
    {
        $s = SettingsSchema::normalize($settings);
        $this->probe($src);
        $im = $this->read($src);

        try {
            $this->rotateFlip($im, $s['adjust']);
            $this->crop($im, $s['crop']);
            $srcW = $im->getImageWidth();
            $this->resize($im, $s);
            if ($im->getImageWidth() < $srcW * 0.9) {
                $im->unsharpMaskImage(0, 0.6, 0.5, 0.02);
            }
            $this->adjust($im, $s['adjust']);
            $this->pad($im, $s);
            foreach ($s['overlays'] as $ov) {
                $this->overlay($im, $ov);
            }
            if ($s['output']['strip']) {
                $im->stripImage();
            }

            if (! is_dir($outDir)) {
                mkdir($outDir, 0775, true);
            }
            $outputs = [];
            [$blob, $q] = $this->encodeWithTarget($im, $s['output']);
            $outputs[] = $this->write($outDir, $baseName.'.webp', $blob, $im->getImageWidth(), $im->getImageHeight(), $q, true);

            foreach ($s['sizes'] as $w) {
                if ($w >= $im->getImageWidth()) {
                    continue;
                }
                $c = clone $im;
                $c->resizeImage($w, (int) max(1, round($im->getImageHeight() * $w / $im->getImageWidth())), Imagick::FILTER_LANCZOS, 1);
                $c->unsharpMaskImage(0, 0.5, 0.4, 0.02);
                $blob = $this->encode($c, $s['output'], $q);
                $outputs[] = $this->write($outDir, $baseName.'-'.$w.'w.webp', $blob, $c->getImageWidth(), $c->getImageHeight(), $q, false);
                $c->clear();
            }

            return $outputs;
        } catch (\ImagickException $e) {
            throw new ImageProcessingException(__('The image could not be processed.'), previous: $e);
        } finally {
            $im->clear();
        }
    }

    // ---------------------------------------------------------------- steps

    protected function read(string $src): Imagick
    {
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, $this->memoryLimit);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, $this->mapLimit);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_WIDTH, $this->maxSide);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_HEIGHT, $this->maxSide);

        try {
            $im = new Imagick;
            $im->readImage($src.'[0]');
            $im->setImageBackgroundColor(new ImagickPixel('transparent'));

            // colour: convert embedded profiles (Adobe RGB, CMYK…) to sRGB; plain CMYK without a profile too
            $profiles = $im->getImageProfiles('icc', false);
            $cmyk = $im->getImageColorspace() === Imagick::COLORSPACE_CMYK;
            if ($profiles && is_file($this->srgbProfile)) {
                $im->profileImage('icc', file_get_contents($this->srgbProfile));
            } elseif ($cmyk) {
                $im->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            }
            if ($im->getImageColorspace() === Imagick::COLORSPACE_GRAY) {
                $im->transformImageColorspace(Imagick::COLORSPACE_SRGB);
            }
            $im->autoOrient();
            $im->setImagePage(0, 0, 0, 0);

            return $im;
        } catch (\ImagickException $e) {
            throw new ImageProcessingException(__('The image could not be read. It may be damaged.'), previous: $e);
        }
    }

    protected function rotateFlip(Imagick $im, array $a): void
    {
        if ($a['rotate']) {
            $im->rotateImage(new ImagickPixel('transparent'), $a['rotate']);
            $im->setImagePage(0, 0, 0, 0);
        }
        if ($a['flip_h']) {
            $im->flopImage();
        }
        if ($a['flip_v']) {
            $im->flipImage();
        }
    }

    protected function crop(Imagick $im, array $crop): void
    {
        $W = $im->getImageWidth();
        $H = $im->getImageHeight();
        if ($crop['rect']) {
            $r = $crop['rect'];
            $x = (int) round($r['x'] * $W);
            $y = (int) round($r['y'] * $H);
            $w = (int) max(1, min($W - $x, round($r['w'] * $W)));
            $h = (int) max(1, min($H - $y, round($r['h'] * $H)));
        } elseif ($ratio = SettingsSchema::aspectRatio($crop['aspect'])) {
            // centre crop to the preset ratio
            if ($W / $H > $ratio) {
                $h = $H;
                $w = (int) max(1, round($H * $ratio));
            } else {
                $w = $W;
                $h = (int) max(1, round($W / $ratio));
            }
            $x = intdiv($W - $w, 2);
            $y = intdiv($H - $h, 2);
        } else {
            return;
        }
        if ($w === $W && $h === $H) {
            return;
        }
        $im->cropImage($w, $h, $x, $y);
        $im->setImagePage(0, 0, 0, 0);
    }

    protected function resize(Imagick $im, array $s): void
    {
        $r = $s['resize'];
        $w0 = $im->getImageWidth();
        $h0 = $im->getImageHeight();
        $up = $r['upscale'];
        $cap = fn (float $k) => $up ? $k : min(1.0, $k);

        // a size preset (OG, hero…) with no explicit resize: scale to the preset width
        $preset = SettingsSchema::ASPECTS[$s['crop']['aspect']][3] ?? null;
        if ($r['mode'] === 'none' && $preset) {
            $r = ['mode' => 'width', 'width' => $preset] + $r;
        }

        switch ($r['mode']) {
            case 'width':
                $k = $cap($r['width'] / $w0);
                break;
            case 'height':
                $k = $cap($r['height'] / $h0);
                break;
            case 'percent':
                $k = $cap($r['percent'] / 100);
                break;
            case 'fit':
                $k = $cap(min($r['width'] ? $r['width'] / $w0 : INF, $r['height'] ? $r['height'] / $h0 : INF));
                break;
            case 'fill':
                $k = max($r['width'] / $w0, $r['height'] / $h0);
                if (! $up && $k > 1) {
                    // too small to fill the box: keep the pixels, only crop to the box ratio
                    $this->cropToRatio($im, $r['width'] / $r['height']);

                    return;
                }
                $this->scale($im, (int) round($w0 * $k), (int) round($h0 * $k));
                $this->cropToRatio($im, $r['width'] / $r['height'], $r['width'], $r['height']);

                return;
            case 'exact':
                $this->scale($im, $r['width'], $r['height']);

                return;
            default:
                return;
        }
        if (abs($k - 1) > 0.0001) {
            $this->scale($im, (int) max(1, round($w0 * $k)), (int) max(1, round($h0 * $k)));
        }
    }

    protected function cropToRatio(Imagick $im, float $ratio, ?int $w = null, ?int $h = null): void
    {
        $W = $im->getImageWidth();
        $H = $im->getImageHeight();
        if (! $w || ! $h) {
            if ($W / $H > $ratio) {
                $h = $H;
                $w = (int) max(1, round($H * $ratio));
            } else {
                $w = $W;
                $h = (int) max(1, round($W / $ratio));
            }
        }
        $w = min($w, $W);
        $h = min($h, $H);
        if ($w !== $W || $h !== $H) {
            $im->cropImage($w, $h, intdiv($W - $w, 2), intdiv($H - $h, 2));
            $im->setImagePage(0, 0, 0, 0);
        }
    }

    protected function scale(Imagick $im, int $w, int $h): void
    {
        $w = max(1, $w);
        $h = max(1, $h);
        if ($w !== $im->getImageWidth() || $h !== $im->getImageHeight()) {
            $im->resizeImage($w, $h, Imagick::FILTER_LANCZOS, 1);
        }
    }

    /** Mirrors the CSS filters used by the editor preview (brightness, contrast, saturate, grayscale, blur). */
    protected function adjust(Imagick $im, array $a): void
    {
        $rgb = Imagick::CHANNEL_RED | Imagick::CHANNEL_GREEN | Imagick::CHANNEL_BLUE;
        $qr = Imagick::getQuantumRange()['quantumRangeLong'];

        if ($a['brightness']) {
            $im->evaluateImage(Imagick::EVALUATE_MULTIPLY, 1 + $a['brightness'] / 100, $rgb);
        }
        if ($a['contrast']) {
            $c = 1 + $a['contrast'] / 100;
            $im->evaluateImage(Imagick::EVALUATE_MULTIPLY, $c, $rgb);
            $im->evaluateImage(Imagick::EVALUATE_ADD, $qr * 0.5 * (1 - $c), $rgb);
        }
        if ($a['saturation']) {
            $im->modulateImage(100, 100 + $a['saturation'], 100);
        }
        if ($a['grayscale']) {
            $im->modulateImage(100, 0, 100);
        }
        if ($a['blur']) {
            // blur is relative to the image width (so the preview matches at any size)
            $this->blur($im, max(0.3, $a['blur'] / 1000 * $im->getImageWidth()));
        }
    }

    /** Fit mode with a background: letterbox onto a W×H canvas filled with a colour or a blurred copy. */
    protected function pad(Imagick $im, array $s): void
    {
        $r = $s['resize'];
        if ($r['mode'] !== 'fit' || $s['background']['mode'] === 'none' || ! $r['width'] || ! $r['height']) {
            return;
        }
        $W = $r['width'];
        $H = $r['height'];
        $w = $im->getImageWidth();
        $h = $im->getImageHeight();
        if ($w === $W && $h === $H) {
            return;
        }
        if ($s['background']['mode'] === 'blur') {
            // blur a small copy and scale it up: a large-sigma blur at full size is very slow
            $canvas = clone $im;
            $k = min(1, 160 / max($W, $H));
            $canvas->cropThumbnailImage(max(8, (int) round($W * $k)), max(8, (int) round($H * $k)));
            $canvas->setImagePage(0, 0, 0, 0);
            $canvas->gaussianBlurImage(0, 4);
            $canvas->resizeImage($W, $H, Imagick::FILTER_TRIANGLE, 1);
            $canvas->evaluateImage(Imagick::EVALUATE_MULTIPLY, 0.85, Imagick::CHANNEL_RED | Imagick::CHANNEL_GREEN | Imagick::CHANNEL_BLUE);
        } else {
            $canvas = new Imagick;
            $canvas->newImage($W, $H, new ImagickPixel($s['background']['color']));
            $canvas->setImageFormat('png');
        }
        $canvas->compositeImage($im, Imagick::COMPOSITE_OVER, intdiv($W - $w, 2), intdiv($H - $h, 2));
        $im->clear();
        $im->addImage($canvas);
        $im->setImagePage(0, 0, 0, 0);
        $canvas->clear();
    }

    protected function overlay(Imagick $im, array $ov): void
    {
        if ($ov['opacity'] <= 0) {
            return;
        }
        $W = $im->getImageWidth();
        $H = $im->getImageHeight();
        $mask = $this->mask($ov, $W, $H);

        $layer = new Imagick;
        $layer->newImage($W, $H, new ImagickPixel($ov['color']));
        $layer->setImageFormat('png');
        $layer->setImageAlphaChannel(Imagick::ALPHACHANNEL_SET);
        $layer->compositeImage($mask, Imagick::COMPOSITE_COPYOPACITY, 0, 0);
        if ($ov['opacity'] < 100) {
            $layer->evaluateImage(Imagick::EVALUATE_MULTIPLY, $ov['opacity'] / 100, Imagick::CHANNEL_ALPHA);
        }
        // ATOP keeps the image's own transparency (overlays never paint over transparent PNG areas)
        $im->compositeImage($layer, Imagick::COMPOSITE_ATOP, 0, 0);
        $layer->clear();
        $mask->clear();
    }

    /** Grayscale mask: white = overlay colour fully applied, black = untouched. */
    protected function mask(array $ov, int $W, int $H): Imagick
    {
        $mask = new Imagick;
        $x = $ov['x'] * $W;
        $y = $ov['y'] * $H;
        $w = $ov['w'] * $W;
        $h = $ov['h'] * $H;

        switch ($ov['type']) {
            case 'full':
                $mask->newImage($W, $H, new ImagickPixel('white'));
                break;
            case 'vignette':
                $mask->setOption('gradient:extent', 'diagonal');
                $mask->newPseudoImage($W, $H, 'radial-gradient:black-white');
                // keep the centre clear, darken mostly towards the corners
                $mask->evaluateImage(Imagick::EVALUATE_POW, 1.6);
                break;
            case 'gradient':
                $mask->newImage($W, $H, new ImagickPixel('black'));
                $gw = (int) max(1, round($w));
                $gh = (int) max(1, round($h));
                $g = new Imagick;
                // gradient:black-white goes from black at the top to white at the bottom (to-bottom)
                [$gW, $gH, $rot] = match ($ov['direction']) {
                    'to-top' => [$gw, $gh, 180],
                    'to-right' => [$gh, $gw, -90],
                    'to-left' => [$gh, $gw, 90],
                    default => [$gw, $gh, 0],
                };
                $g->newPseudoImage($gW, $gH, 'gradient:black-white');
                if ($rot) {
                    $g->rotateImage(new ImagickPixel('black'), $rot);
                    $g->setImagePage(0, 0, 0, 0);
                }
                $mask->compositeImage($g, Imagick::COMPOSITE_COPY, (int) round($x), (int) round($y));
                $g->clear();
                // past the gradient end the colour stays solid within the same band (e.g. under text at the bottom)
                $after = match ($ov['direction']) {
                    'to-top' => [$x, 0, $x + $w, $y],
                    'to-right' => [$x + $w, $y, $W, $y + $h],
                    'to-left' => [0, $y, $x, $y + $h],
                    default => [$x, $y + $h, $x + $w, $H],
                };
                $after = array_map(fn ($v) => (int) round($v), $after);
                if ($after[2] > $after[0] && $after[3] > $after[1]) {
                    $d = new ImagickDraw;
                    $d->setFillColor(new ImagickPixel('white'));
                    $d->rectangle($after[0], $after[1], $after[2] - 1, $after[3] - 1);
                    $mask->drawImage($d);
                }
                break;
            default:
                $mask->newImage($W, $H, new ImagickPixel('black'));
                $d = new ImagickDraw;
                $d->setFillColor(new ImagickPixel('white'));
                $d->setStrokeOpacity(0);
                $cx = $x + $w / 2;
                $cy = $y + $h / 2;
                $min = min($w, $h);
                match ($ov['type']) {
                    'square' => $d->rectangle($cx - $min / 2, $cy - $min / 2, $cx + $min / 2 - 1, $cy + $min / 2 - 1),
                    'circle' => $d->ellipse($cx, $cy, $min / 2, $min / 2, 0, 360),
                    'ellipse' => $d->ellipse($cx, $cy, $w / 2, $h / 2, 0, 360),
                    'rounded' => $d->roundRectangle($x, $y, $x + $w - 1, $y + $h - 1, $min * $ov['radius'] / 100, $min * $ov['radius'] / 100),
                    default => $d->rectangle($x, $y, $x + $w - 1, $y + $h - 1),
                };
                $mask->drawImage($d);
        }

        $mask->setImageFormat('png');
        $mask->setImageAlphaChannel(Imagick::ALPHACHANNEL_OFF);
        $mask->transformImageColorspace(Imagick::COLORSPACE_GRAY);

        if ($ov['feather'] && ! in_array($ov['type'], ['full', 'vignette'], true)) {
            $this->blur($mask, max(0.5, $ov['feather'] / 100 * min($W, $H) * 0.25));
        }
        if ($ov['invert']) {
            $mask->negateImage(false);
        }

        return $mask;
    }

    /**
     * Gaussian blur that stays fast for large sigmas: past sigma 6 the image is shrunk, blurred with a
     * small sigma and scaled back (a sigma of 90 at full size takes minutes; this takes milliseconds).
     */
    protected function blur(Imagick $im, float $sigma): void
    {
        if ($sigma <= 6) {
            $im->gaussianBlurImage(0, $sigma);

            return;
        }
        $w = $im->getImageWidth();
        $h = $im->getImageHeight();
        $k = 6 / $sigma;
        $im->resizeImage((int) max(2, round($w * $k)), (int) max(2, round($h * $k)), Imagick::FILTER_TRIANGLE, 1);
        $im->gaussianBlurImage(0, 6);
        $im->resizeImage($w, $h, Imagick::FILTER_TRIANGLE, 1);
    }

    // ---------------------------------------------------------------- encoding

    /** @return array{0:string,1:?int} blob and the quality used (null for lossless) */
    protected function encodeWithTarget(Imagick $im, array $o): array
    {
        if ($o['lossless']) {
            return [$this->encode($im, $o, null), null];
        }
        $q = $o['quality'];
        $target = $o['target_kb'] ? $o['target_kb'] * 1024 : null;
        $blob = $this->encode($im, $o, $q);
        if (! $target || strlen($blob) <= $target) {
            return [$blob, $q];
        }
        // binary search for the highest quality that fits (fast method while searching)
        $lo = 5;
        $hi = $q - 1;
        $best = $lo;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if (strlen($this->encode($im, $o, $mid, 4)) <= $target) {
                $best = $mid;
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }

        return [$this->encode($im, $o, $best), $best];
    }

    protected function encode(Imagick $im, array $o, ?int $quality, int $method = 6): string
    {
        $c = clone $im;
        $c->setImageFormat('webp');
        $c->setOption('webp:method', (string) $method);
        if ($o['lossless'] || $quality === null) {
            $c->setOption('webp:lossless', 'true');
            $c->setImageCompressionQuality(100);
        } else {
            $c->setOption('webp:lossless', 'false');
            $c->setImageCompressionQuality($quality);
            $c->setOption('webp:alpha-quality', '100');
        }
        $blob = $c->getImageBlob();
        $c->clear();

        return $blob;
    }

    protected function write(string $dir, string $filename, string $blob, int $w, int $h, ?int $q, bool $main): array
    {
        $path = rtrim($dir, '/').'/'.$filename;
        file_put_contents($path, $blob);

        return ['path' => $path, 'filename' => $filename, 'width' => $w, 'height' => $h, 'bytes' => strlen($blob), 'quality' => $q, 'is_main' => $main];
    }
}
