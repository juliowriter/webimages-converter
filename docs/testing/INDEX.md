# Testing

How WebImage is tested: the PHPUnit suites and what each test covers, the test environment, and manual browser checks with headless Chromium.

## Documents

| Document | Description |
|----------|-------------|
| [TESTING.md](TESTING.md) | Running `php artisan test` ; `phpunit.xml` environment (sqlite in memory, sync queue, fake Tayon, `WI_MIN_FORM_SECONDS=0`, no MX checks, empty Turnstile and email keys); every test file and test method with what it covers; Imagick-generated fixtures; `Http::fake` / `Http::swap`; the `BROWSER` headers constant; the skipped EXIF test; screenshots at phone and desktop widths with headless Chromium over CDP from Node 24; Cloudflare's Turnstile test keys |

## Quick Reference

- Run: `php artisan test --compact`.
- Suite size: 105 tests (104 pass, 1 skipped: `test_exif_orientation_is_applied`), about a minute.
- Upload tests must send `ConverterFlowTest::BROWSER` headers: scripted user agents and requests without `Accept-Language` are refused with 403.
- Turnstile test keys (always pass): site `1x00000000000000000000AA`, secret `1x0000000000000000000000000000000AA`; local `.env` only.
