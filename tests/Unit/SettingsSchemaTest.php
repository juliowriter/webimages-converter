<?php

namespace Tests\Unit;

use App\Services\SettingsSchema;
use Tests\TestCase;

class SettingsSchemaTest extends TestCase
{
    public function test_defaults_for_garbage(): void
    {
        $this->assertSame(SettingsSchema::defaults(), SettingsSchema::normalize(null));
        $this->assertSame(SettingsSchema::defaults(), SettingsSchema::normalize(['resize' => 'x', 'nope' => 1]));
    }

    public function test_clamps_values(): void
    {
        $s = SettingsSchema::normalize([
            'resize' => ['mode' => 'width', 'width' => 999999],
            'output' => ['quality' => 500, 'target_kb' => '0'],
            'adjust' => ['brightness' => -900, 'rotate' => 45, 'blur' => 'abc'],
            'background' => ['mode' => 'color', 'color' => 'red'],
            'sizes' => [480, '480', 10, 99999, 768],
        ]);
        $this->assertSame(8000, $s['resize']['width']);
        $this->assertSame(100, $s['output']['quality']);
        $this->assertNull($s['output']['target_kb']);
        $this->assertSame(-100, $s['adjust']['brightness']);
        $this->assertSame(0, $s['adjust']['rotate']);
        $this->assertSame(0, $s['adjust']['blur']);
        $this->assertSame('#ffffff', $s['background']['color']);
        $this->assertSame([480, 768], $s['sizes']);
    }

    public function test_resize_mode_without_dimensions_falls_back(): void
    {
        $this->assertSame('none', SettingsSchema::normalize(['resize' => ['mode' => 'fill', 'width' => 100]])['resize']['mode']);
        $this->assertSame('fit', SettingsSchema::normalize(['resize' => ['mode' => 'fit', 'height' => 100]])['resize']['mode']);
    }

    public function test_overlays_are_limited_and_cleaned(): void
    {
        $ov = array_fill(0, 9, ['type' => 'rect', 'x' => -1, 'y' => 0.9, 'w' => 5, 'h' => 0.5, 'opacity' => 300, 'color' => '#ABCDEF', 'evil' => '<script>']);
        $ov[] = ['type' => 'unknown'];
        $s = SettingsSchema::normalize(['overlays' => $ov]);
        $this->assertCount(5, $s['overlays']);
        $o = $s['overlays'][0];
        $this->assertSame(0.0, (float) $o['x']);
        $this->assertSame(1.0, (float) $o['w']);
        $this->assertEqualsWithDelta(0.1, $o['h'], 0.0001); // clipped to the frame
        $this->assertSame(100, $o['opacity']);
        $this->assertSame('#abcdef', $o['color']);
        $this->assertArrayNotHasKey('evil', $o);
        // full overlays always cover the frame and cannot be inverted
        $f = SettingsSchema::overlay(['type' => 'full', 'x' => 0.5, 'invert' => true]);
        $this->assertSame([0.0, 1.0, false], [$f['x'], $f['w'], $f['invert']]);
    }

    public function test_merge_overrides(): void
    {
        $base = ['resize' => ['mode' => 'width', 'width' => 1200], 'overlays' => [['type' => 'full', 'opacity' => 40]]];
        $m = SettingsSchema::merge($base, ['crop' => ['aspect' => 'free', 'rect' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.5, 'h' => 0.5]], 'overlays' => []]);
        $this->assertSame(1200, $m['resize']['width']);
        $this->assertSame([], $m['overlays']);
        $this->assertSame(0.5, $m['crop']['rect']['w']);
        $this->assertCount(1, SettingsSchema::merge($base, ['adjust' => ['grayscale' => true]])['overlays']);
    }
}
