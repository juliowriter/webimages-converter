<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Every literal __() / trans_choice() string is translated in lang/pt_BR.json and lang/es.json, with the same placeholders. */
class TranslationsTest extends TestCase
{
    protected function keys(): array
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(
            glob("$root/app/{,*/,*/*/,*/*/*/}*.php", GLOB_BRACE),
            glob("$root/resources/views/{,*/,*/*/,*/*/*/}*.blade.php", GLOB_BRACE),
            glob("$root/routes/*.php"),
        );
        $keys = [];
        foreach ($files as $f) {
            $src = file_get_contents($f);
            preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $src, $m);
            foreach ($m[1] as $k) {
                $k = str_replace("\\'", "'", $k);
                if ($k !== '' && ! str_starts_with($k, 'marketing.')) {
                    $keys[$k] = substr($f, strlen($root) + 1);
                }
            }
        }

        return $keys;
    }

    protected function placeholders(string $s): array
    {
        preg_match_all('/:([a-z_]+)/i', $s, $m);
        $p = array_unique($m[1]);
        sort($p);

        return $p;
    }

    public function test_every_string_is_translated_with_the_same_placeholders(): void
    {
        $root = dirname(__DIR__, 2);
        $keys = $this->keys();
        $this->assertGreaterThan(200, count($keys));
        foreach (['pt_BR', 'es'] as $locale) {
            $t = json_decode(file_get_contents("$root/lang/$locale.json"), true);
            foreach ($keys as $key => $file) {
                $this->assertArrayHasKey($key, $t, "$locale.json is missing \"$key\" (used in $file)");
                $this->assertSame($this->placeholders($key), $this->placeholders($t[$key]), "$locale.json placeholders differ for \"$key\"");
            }
        }
    }
}
