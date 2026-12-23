<?php

namespace Tests\Unit;

use App\Services\ImageProcessingException;
use App\Services\ImageProcessor;
use Illuminate\Support\Facades\File;
use Imagick;
use ImagickDraw;
use ImagickPixel;
use Tests\TestCase;

class ImageProcessorTest extends TestCase
{
    protected string $dir;

    protected ImageProcessor $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/wi-test-'.uniqid();
        mkdir($this->dir);
        $this->p = new ImageProcessor;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    protected function make(string $name, int $w, int $h, string $color = 'white', string $format = 'png', ?callable $tweak = null): string
    {
        $im = new Imagick;
        $im->newImage($w, $h, new ImagickPixel($color));
        if ($tweak) {
            $tweak($im);
        }
        $im->setImageFormat($format);
        $path = "$this->dir/$name";
        $im->writeImage($path);

        return $path;
    }

    protected function px(string $file, int $x, int $y): array
    {
        $c = (new Imagick($file))->getImagePixelColor($x, $y)->getColor(true);

        return [(int) round($c['r'] * 255), (int) round($c['g'] * 255), (int) round($c['b'] * 255), round($c['a'], 2)];
    }

    protected function convertFile(string $src, array $settings, string $name = 'out'): array
    {
        return $this->p->process($src, $settings, "$this->dir/out", $name);
    }

    public function test_converts_jpg_to_webp_and_keeps_size_by_default(): void
    {
        $o = $this->convertFile($this->make('a.jpg', 640, 480, '#3366cc', 'jpeg'), []);
        $this->assertCount(1, $o);
        $this->assertSame('out.webp', $o[0]['filename']);
        $this->assertSame([640, 480], [$o[0]['width'], $o[0]['height']]);
        $head = file_get_contents($o[0]['path'], false, null, 0, 12);
        $this->assertSame('RIFF', substr($head, 0, 4));
        $this->assertSame('WEBP', substr($head, 8, 4));
        $this->assertSame(80, $o[0]['quality']);
    }

    public function test_resize_modes(): void
    {
        $src = $this->make('b.png', 2000, 1000);
        $dims = function ($s) use ($src) { $o = $this->convertFile($src, $s)[0]; return [$o["width"], $o["height"]]; };
        $this->assertSame([1000, 500], $dims(['resize' => ['mode' => 'width', 'width' => 1000]]));
        $this->assertSame([600, 300], $dims(['resize' => ['mode' => 'height', 'height' => 300]]));
        $this->assertSame([800, 400], $dims(['resize' => ['mode' => 'fit', 'width' => 800, 'height' => 800]]));
        $this->assertSame([400, 400], $dims(['resize' => ['mode' => 'fill', 'width' => 400, 'height' => 400]]));
        $this->assertSame([300, 300], $dims(['resize' => ['mode' => 'exact', 'width' => 300, 'height' => 300]]));
        $this->assertSame([500, 250], $dims(['resize' => ['mode' => 'percent', 'percent' => 25]]));
        // no upscaling unless allowed
        $this->assertSame([2000, 1000], $dims(['resize' => ['mode' => 'width', 'width' => 4000]]));
        $this->assertSame([4000, 2000], $dims(['resize' => ['mode' => 'width', 'width' => 4000, 'upscale' => true]]));
        // fit with a background pads to the exact box
        $this->assertSame([800, 800], $dims(['resize' => ['mode' => 'fit', 'width' => 800, 'height' => 800], 'background' => ['mode' => 'color', 'color' => '#ff0000']]));
    }

    public function test_crop_presets_rect_and_rotation(): void
    {
        $src = $this->make('c.png', 3000, 2000);
        $o = $this->convertFile($src, ['crop' => ['aspect' => 'og']])[0];
        $this->assertSame([1200, 630], [$o['width'], $o['height']]);

        $o = $this->convertFile($src, ['crop' => ['aspect' => '1:1']])[0];
        $this->assertSame([2000, 2000], [$o['width'], $o['height']]);

        // rect is relative to the rotated image: 90° turns 3000×2000 into 2000×3000
        $o = $this->convertFile($src, ['adjust' => ['rotate' => 90], 'crop' => ['aspect' => 'free', 'rect' => ['x' => 0, 'y' => 0, 'w' => 0.5, 'h' => 0.5]]])[0];
        $this->assertSame([1000, 1500], [$o['width'], $o['height']]);
    }

    public function test_exif_orientation_is_applied(): void
    {
        $src = $this->make('d.jpg', 400, 200, 'white', 'jpeg', fn ($im) => $im->setImageOrientation(Imagick::ORIENTATION_RIGHTTOP));
        [$w, $h] = $this->p->probe($src);
        $o = $this->convertFile($src, [])[0];
        if ((new Imagick($src))->getImageOrientation() === Imagick::ORIENTATION_RIGHTTOP) {
            $this->assertSame([200, 400], [$w, $h]);
            $this->assertSame([200, 400], [$o['width'], $o['height']]);
        } else {
            $this->markTestSkipped('ImageMagick did not write the EXIF orientation');
        }
    }

    public function test_srcset_widths_skip_larger_than_source(): void
    {
        $o = $this->convertFile($this->make('e.png', 1000, 500), ['sizes' => [480, 768, 1920]], 'pic');
        $this->assertSame(['pic.webp', 'pic-480w.webp', 'pic-768w.webp'], array_column($o, 'filename'));
        $this->assertSame([1000, 480, 768], array_column($o, 'width'));
        $this->assertSame([true, false, false], array_column($o, 'is_main'));
    }

    public function test_transparency_is_kept_and_overlays_do_not_paint_it(): void
    {
        $src = $this->make('f.png', 200, 200, 'transparent', 'png', function ($im) {
            $d = new ImagickDraw;
            $d->setFillColor('red');
            $d->rectangle(50, 50, 149, 149);
            $im->drawImage($d);
        });
        $o = $this->convertFile($src, ['overlays' => [['type' => 'full', 'color' => '#0000ff', 'opacity' => 50]]])[0];
        $this->assertSame(0.0, (float) $this->px($o['path'], 5, 5)[3]);
        [$r, $g, $b, $a] = $this->px($o['path'], 100, 100);
        $this->assertEqualsWithDelta(128, $r, 6);
        $this->assertEqualsWithDelta(128, $b, 6);
        $this->assertSame(1.0, (float) $a);

        $o = $this->convertFile($src, ['output' => ['lossless' => true]])[0];
        $this->assertNull($o['quality']);
        $this->assertSame(0.0, (float) $this->px($o['path'], 5, 5)[3]);
    }

    public function test_overlay_shapes_invert_and_gradient(): void
    {
        $src = $this->make('g.png', 1000, 1000);

        $o = $this->convertFile($src, ['overlays' => [['type' => 'rect', 'x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 0.5, 'opacity' => 50]]])[0];
        $this->assertEqualsWithDelta(128, $this->px($o['path'], 750, 250)[0], 4);
        $this->assertEqualsWithDelta(255, $this->px($o['path'], 250, 750)[0], 2);

        $o = $this->convertFile($src, ['overlays' => [['type' => 'circle', 'x' => 0.25, 'y' => 0.25, 'w' => 0.5, 'h' => 0.5, 'invert' => true, 'opacity' => 100, 'color' => '#ff0000']]])[0];
        $this->assertSame([255, 255, 255], array_slice($this->px($o['path'], 500, 500), 0, 3));
        $this->assertEqualsWithDelta(0, $this->px($o['path'], 10, 10)[1], 4);

        // gradient to the bottom between 50% and 75%, solid below
        $o = $this->convertFile($src, ['overlays' => [['type' => 'gradient', 'x' => 0, 'y' => 0.5, 'w' => 1, 'h' => 0.25, 'direction' => 'to-bottom', 'opacity' => 100]]])[0];
        $this->assertEqualsWithDelta(255, $this->px($o['path'], 500, 400)[0], 2);
        $this->assertEqualsWithDelta(128, $this->px($o['path'], 500, 625)[0], 8);
        $this->assertEqualsWithDelta(0, $this->px($o['path'], 500, 900)[0], 3);
    }

    public function test_adjustments(): void
    {
        $src = $this->make('h.png', 100, 100, '#c86432');
        $o = $this->convertFile($src, ['adjust' => ['brightness' => -50]])[0];
        $this->assertEqualsWithDelta(100, $this->px($o['path'], 50, 50)[0], 3);
        $o = $this->convertFile($src, ['adjust' => ['grayscale' => true]])[0];
        [$r, $g, $b] = $this->px($o['path'], 50, 50);
        $this->assertEqualsWithDelta($r, $g, 3);
        $this->assertEqualsWithDelta($g, $b, 3);
    }

    public function test_target_size_lowers_quality(): void
    {
        $src = $this->make('i.jpg', 1600, 1200, 'white', 'jpeg', function ($im) {
            $n = new Imagick;
            $n->newPseudoImage(1600, 1200, 'plasma:fractal');
            $im->compositeImage($n, Imagick::COMPOSITE_OVER, 0, 0);
        });
        $free = $this->convertFile($src, ['output' => ['quality' => 90]], 'free')[0];
        $o = $this->convertFile($src, ['output' => ['quality' => 90, 'target_kb' => 40]], 'small')[0];
        $this->assertLessThan(90, $o['quality']);
        $this->assertLessThan($free['bytes'], $o['bytes']);
        $this->assertLessThanOrEqual(40 * 1024, $o['bytes']);
    }

    public function test_metadata_is_stripped_by_default(): void
    {
        $src = $this->make('j.jpg', 300, 200, 'white', 'jpeg', fn ($im) => $im->setImageProperty('comment', 'secret'));
        $o = $this->convertFile($src, [])[0];
        $this->assertStringNotContainsString('secret', file_get_contents($o['path']));
    }

    public function test_rejects_invalid_and_oversized_files(): void
    {
        file_put_contents("$this->dir/bad.jpg", 'not an image');
        $this->expectException(ImageProcessingException::class);
        $this->p->probe("$this->dir/bad.jpg");
    }

    public function test_rejects_too_many_pixels(): void
    {
        $p = new ImageProcessor(maxSide: 500, maxPixels: 100_000);
        $this->expectException(ImageProcessingException::class);
        $p->probe($this->make('k.png', 600, 100));
    }
}
