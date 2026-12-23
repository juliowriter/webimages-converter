# Testing

How to run the WebImage test suite, what the test environment looks like, what every test covers, and how to check pages by hand in headless Chromium. Read it before adding a feature (add a test next to the closest existing one).

---

## Running the suite

```bash
php artisan test --compact          # whole suite, about 1 minute
php artisan test --filter=ConverterFlowTest
php artisan test tests/Unit/ImageProcessorTest.php
```

- If you run the tests as root on a server, give `storage/` and `bootstrap/cache` back to the web server user afterwards (`chown -R nginx:nginx storage bootstrap/cache`), or PHP-FPM and the queue worker can no longer write there.
- Expected result: **105 tests, 104 passed, 1 skipped** (`test_exif_orientation_is_applied`, see below).
- `composer test` does `config:clear` first, then `php artisan test`.

## Test environment (`phpunit.xml`)

Two suites: `Unit` (`tests/Unit`) and `Feature` (`tests/Feature`). Every test class extends `Tests\TestCase` (the full Laravel app boots, even for unit tests), except `tests/Unit/TranslationsTest.php`, a plain `PHPUnit\Framework\TestCase` that only reads files. Environment overrides:

| Variable | Value | Why |
|----------|-------|-----|
| `APP_ENV` | `testing` | |
| `APP_INDEXABLE` | `true` | SEO tests check the production robots policy |
| `DB_CONNECTION` / `DB_DATABASE` / `DB_URL` | `sqlite` / `:memory:` / empty | Every test class uses `RefreshDatabase` where it needs tables; MariaDB is never touched |
| `QUEUE_CONNECTION` | `sync` | Jobs (`MakePreview`, `ProcessImage`, `ImportFromTayon`, `SaveToTayon`) run inline, so a test can upload, convert and assert outputs in one go |
| `CACHE_STORE` / `SESSION_DRIVER` | `array` / `array` | |
| `MAIL_MAILER` | `array` | |
| `BCRYPT_ROUNDS` | `4` | speed |
| `TAYON_MEDIA_FAKE` | `true` | `FakeTayonMedia` instead of the real API |
| `WI_QUEUE` | `images` | |
| `WI_MIN_FORM_SECONDS` | `0` | forms can be submitted instantly |
| `WI_EMAIL_MX_CHECK` | `false` | no DNS lookups |
| `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` | empty | Turnstile off unless a test turns it on |
| `TAYON_EMAIL_API_KEY` | empty | local email checks only |
| `PULSE_ENABLED`, `TELESCOPE_ENABLED`, `NIGHTWATCH_ENABLED`, `BROADCAST_CONNECTION`, `APP_MAINTENANCE_DRIVER` | off / `null` / `file` | skeleton defaults |

Anything not listed (for example `REXSET_EMAIL_API_KEY`, `TAYON_MEDIA_API_URL`) comes from your `.env`. No test sends email or calls the real Tayon API: the password-reset flow has no test, and `TayonMediaClientTest` fakes HTTP.

## Patterns

### Fixtures are generated with Imagick

There are no image files in `tests/`. Each test draws what it needs:

- `ImageProcessorTest::make($name, $w, $h, $color, $format, $tweak)` creates a solid image with `Imagick::newImage()`, lets `$tweak` draw on it (shapes, a `plasma:fractal` for compressible noise, an EXIF orientation, a comment) and writes it to a temp folder `sys_get_temp_dir()/wi-test-{uniqid}`, deleted in `tearDown()`. `px($file, $x, $y)` reads back one pixel as `[r, g, b, alpha]`.
- `ConverterFlowTest::jpeg($name, $w, $h)` builds an 800×600 blue JPEG and wraps it in `UploadedFile::fake()->createWithContent()`.
- `ConverterFlowTest` sets `webimage.work_dir = work-testing` and `services.tayon.fake_dir = storage/framework/testing/fake-tayon`, and deletes `storage/app/private/work-testing` before and after each test, so real batches are never touched.

### Guests and cookies

`Visitor::setGuestToken($uuid)` sets the static guest identity for Livewire tests; HTTP requests carry it with `withUnencryptedCookie(Visitor::COOKIE, $uuid)` (the `wi_guest` cookie is excluded from encryption). `Visitor::reset()` runs in `tearDown()`. HTTP requests in between reset the static visitor, which is why `convert()` calls `setGuestToken()` again.

### Browser headers for uploads

`HumanCheck::looksScripted()` refuses user agents shorter than 20 characters or matching library names (`curl`, `python-requests`, `guzzlehttp`, `headlesschrome`, …) and requests without `Accept-Language`. Laravel's test client sends neither a browser UA nor `Accept-Language`, so every upload and human-check request uses:

```php
public const BROWSER = ['Accept' => 'application/json', 'Accept-Language' => 'en-US,en;q=0.9',
    'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'];
// tests/Feature/ConverterFlowTest.php; BotProtectionTest reuses ConverterFlowTest::BROWSER
```

### Faking HTTP: `Http::fake` and `Http::swap`

`Http::fake()` stubs accumulate within a test, and the first matching stub wins. To replace earlier stubs, swap in a fresh factory first:

```php
Http::swap(new \Illuminate\Http\Client\Factory); // drop earlier stubs
Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $passes])]);
```

`BotProtectionTest::turnstileOn($passes)` sets fake Turnstile keys and does exactly this. `Http::assertSent()`, `Http::assertNothingSent()` and `Http::recorded()` check what was called (for example, that Cloudflare is asked only once per session).

### Turning features on in a test

| Need | How |
|------|-----|
| Turnstile on | `config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret'])` + fake `challenges.cloudflare.com/*` |
| Email API on | `config(['services.tayon_email.key' => 'k', 'services.tayon_email.url' => 'https://contact-api.example.test'])` + fake it |
| Connected Tayon account | `session([TayonSession::KEY => 'demo-key-123456'])` |
| Already passed the human check | `HumanCheck::markHuman()` |
| Different limits | `config(['webimage.limits.guest.max_files' => 1, …])` |
| A different Tayon client | `$this->app->bind(TayonMedia::class, fn () => new class extends FakeTayonMedia { … })` |
| Admin | `$u->forceFill(['is_admin' => true])->save(); $this->actingAs($u)` |

## Test files

### `tests/Unit/SettingsSchemaTest.php` (5)

| Test | Covers |
|------|--------|
| `test_defaults_for_garbage` | `normalize(null)` and garbage input return `SettingsSchema::defaults()` |
| `test_clamps_values` | width capped at 8000, quality at 100, `target_kb` `'0'` → null, brightness ≥ -100, rotate only 0/90/180/270, invalid blur → 0, invalid colour → `#ffffff`, sizes deduplicated, sorted and bounded |
| `test_resize_mode_without_dimensions_falls_back` | `fill` without height → `none`; `fit` with one side stays `fit` |
| `test_overlays_are_limited_and_cleaned` | at most 5 overlays, unknown types dropped, boxes clipped to the frame, opacity ≤ 100, colour lower-cased, unknown keys removed; `full` always covers the frame and cannot be inverted |
| `test_merge_overrides` | `merge()`: per-image overrides replace sections (an empty overlay list wins), untouched sections keep batch values |

### `tests/Unit/ImageProcessorTest.php` (12)

| Test | Covers |
|------|--------|
| `test_converts_jpg_to_webp_and_keeps_size_by_default` | one output `out.webp`, same size, RIFF/WEBP header, quality 80 |
| `test_resize_modes` | `width`, `height`, `fit`, `fill`, `exact`, `percent`; no upscaling unless `upscale`; `fit` + background colour pads to the exact box |
| `test_crop_presets_rect_and_rotation` | `og` preset → 1200×630, `1:1`, and a crop rect taken relative to the rotated image |
| `test_exif_orientation_is_applied` | an image tagged `RIGHTTOP` probes and converts as portrait (skipped, see below) |
| `test_srcset_widths_skip_larger_than_source` | `sizes` produce `-480w`, `-768w` files, widths above the source are skipped, only the main file has `is_main` |
| `test_transparency_is_kept_and_overlays_do_not_paint_it` | a full overlay tints only opaque pixels (ATOP), transparent pixels stay transparent; lossless output has `quality` null and keeps alpha |
| `test_overlay_shapes_invert_and_gradient` | rect at 50% opacity, inverted circle, gradient band `to-bottom` (clear above, 50% in the middle, solid below) |
| `test_adjustments` | brightness -50 darkens; grayscale makes r = g = b |
| `test_target_size_lowers_quality` | `target_kb` binary search lowers quality and stays under the target |
| `test_metadata_is_stripped_by_default` | an image comment does not survive |
| `test_rejects_invalid_and_oversized_files` | `probe()` throws `ImageProcessingException` for a non-image |
| `test_rejects_too_many_pixels` | `maxSide` / `maxPixels` guard in `probe()` |

### `tests/Unit/TranslationsTest.php` (1)

| Test | Covers |
|------|--------|
| `test_every_string_is_translated_with_the_same_placeholders` | every literal `__('…')` / `trans_choice('…')` string in `app/`, `resources/views` and `routes/` (except `marketing.*` keys) exists in `lang/pt_BR.json` and `lang/es.json` with the same `:placeholders`; more than 200 strings are found |

### `tests/Feature/ConverterFlowTest.php` (18)

| Test | Covers |
|------|--------|
| `test_guest_uploads_converts_and_downloads` | guest batch → upload (status `pending`, preview made) → convert with resize + `sizes` → outputs `my-photo.webp`, `my-photo-200w.webp`; download headers; ZIP; another browser gets 404 on files and `/b/{uuid}`; converting again with the same settings is a no-op notice |
| `test_upload_rejects_bad_files_and_enforces_batch_limits` | non-image 422, over the MB limit 422, over `max_files` 422 |
| `test_hourly_limits_guest_account_and_tayon` | guest per-hour limit blocks `convert()` with a notice; a connected Tayon key removes the limit |
| `test_account_limit_is_50_per_hour` | `Limits::perHour()` / `maxFiles()`: 50/50 for accounts, 20/10 for guests |
| `test_per_image_overrides_and_editor_scope_all` | `saveEdit` with scope `image` stores overrides; scope `all` updates batch settings and clears the rect; the image's own crop wins at conversion |
| `test_presets` | built-in preset `og`; an account saves a user preset and applies it as `u:{id}` |
| `test_signing_up_claims_guest_batches` | `Register` moves the guest's batch to the new user, clears `guest_token`, extends `expires_at` |
| `test_prune_deletes_expired_files_and_keeps_rows` | `webimage:prune` deletes the folder, nulls `path_original`, sets `purged_at`, keeps rows; ZIP then returns 410 |
| `test_convert_button_says_what_will_be_converted` | "Convert to WebP" before the first conversion, then "All images converted" (never "Convert again"); one more upload → "Convert 1 new image"; new + changed quality → "Convert 2 images"; only changed → "Apply the new settings to 2 images" |
| `test_a_busy_batch_refuses_uploads_settings_and_tayon_adds` | a `queued` batch: upload 409; a settings change is reverted, `applyPreset` and `addFromTayon` change nothing |
| `test_prune_releases_stuck_batches_and_deleting_a_user_deletes_files` | images and batch `queued` for 7 h → `failed` after prune; `User::deleteWithFiles()` removes the batch folder and row |
| `test_a_revoked_tayon_key_stops_counting_as_connected` | a demo key is connected (no hourly limit); the key `invalid` is rejected by `connected()`, dropped from the session, and the guest limit (20) is back |
| `test_changing_the_email_needs_the_password_and_a_real_address` | profile email change: no password → `emailPassword` error; disposable address → `email` error; valid → saved; a name-only change needs no password |
| `test_queue_retry_after_is_longer_than_every_job_timeout` | `queue.connections.database.retry_after` is greater than the `$timeout` of all four jobs |
| `test_tayon_pick_import_and_save` | `TayonPanel`: bad key refused, demo key connects, pick dispatches `tayon-picked`; `addFromTayon` imports (source `tayon`, preview made); convert; save into a new folder sets `tayon_saved_uid` |
| `test_view_only_tayon_key_cannot_save` | `can_upload: false` shows the view-only message and `save()` does nothing |
| `test_pages_render` | `/b/{uuid}`, `/history` (links the batch) and a use-case page (contains `wiConverter`) |
| `test_admin_pages` | all 7 admin pages return 200 for an admin, 404 for a normal user |

### `tests/Feature/BotProtectionTest.php` (13)

| Test | Covers |
|------|--------|
| `test_honeypot_blocks_sign_up` | filled `website` field → error, no user |
| `test_too_fast_submission_is_blocked` | `min_form_seconds = 5` → error, no user |
| `test_turnstile_failure_blocks_and_success_passes` | Cloudflare `success: false` blocks sign-up; `true` passes; request carries `secret` and `response` |
| `test_turnstile_on_login` | failed Turnstile blocks login |
| `test_turnstile_runs_once_per_session_and_the_widget_then_disappears` | after one pass, a wrong password does not re-run Turnstile or show the widget; Cloudflare is called once in total |
| `test_passing_the_converter_check_also_covers_the_forms` | `HumanCheck::markHuman()` hides the widget on Register and no request reaches Cloudflare |
| `test_disposable_and_typo_emails_are_rejected` | `mailinator.com` and subdomains refused; `gmial.com` suggests `gmail.com` |
| `test_email_validator_port` | local port: valid plus-address, typo reason and suggestion, `gmailcom`, `hotmail.combr`, protected name `yopmail` is disposable not a typo, syntax errors, valid `.com.br` |
| `test_email_validation_uses_the_tayon_api_when_configured` | with a key: Bearer request, `invalid mx server` → `mx`; API 500 → local checks decide |
| `test_scripted_uploads_are_refused` | `python-requests` UA → 403 |
| `test_guest_must_pass_turnstile_before_uploading` | upload 403 with `human: false`; `POST /human-check` → 200; upload then succeeds |
| `test_a_connected_tayon_account_counts_as_human` | a session Tayon key makes `HumanCheck::required()` false |
| `test_public_pages_never_load_turnstile` | `/`, `/pt-br`, `/jpg-to-webp`, `/how-it-works` have no Turnstile `<script src>` and no `X-Robots-Tag` |

### `tests/Feature/PromoTest.php` (6)

| Test | Covers |
|------|--------|
| `test_default_promos_show_in_sidebar_and_home_in_every_locale` | default HTML of both slots in en, pt_BR and es, with UTM links |
| `test_off_mode_hides_the_box` | mode `off` hides the home slot only |
| `test_image_mode_renders_picture_and_serves_the_file` | image mode renders `<picture>` with breakpoints and alt; the `<img>` carries the `sm` image's size (phones get the phone image); `/promo/{file}` is `immutable`; path traversal is 404 |
| `test_admin_page_is_admin_only_and_saves` | 404 for non-admins; saving per-locale HTML; image mode without an image is a validation error |
| `test_admin_can_upload_an_image` | upload stores dimensions and file; `removeImage` deletes it and turns the slot off |
| `test_legal_links_follow_the_locale` | terms and privacy links use the tayon.ai locale prefix; the session keeps the locale on `/register` |

### `tests/Feature/SeoTest.php` (8 methods, 28 cases)

| Test | Covers |
|------|--------|
| `test_marketing_page_is_indexable_and_localized` | data provider `pages()`: all 21 page × locale URLs; no `X-Robots-Tag`, `<html lang>`, robots meta, canonical, 4 hreflang tags, localized title, description ≤ 160 chars, JSON-LD with `WebApplication` and `FAQPage`, exactly one `<h1>` |
| `test_marketing_url_sets_session_locale` | `/pt-br` and `/es/como-funciona` set the session locale |
| `test_private_pages_are_noindex` | `/history` → `noindex, nofollow`; `/login` → `noindex, follow` |
| `test_nothing_is_indexable_when_disabled` | `app.indexable = false` → noindex everywhere |
| `test_sitemap_lists_every_page_and_locale` | valid XML, 21 URLs, hreflang |
| `test_llms_files` | `/llms.txt` and `/llms-full.txt` content |
| `test_locale_switch_from_marketing_page_goes_to_alternate` | `/locale/es` from `/how-it-works` → `/es/como-funciona` |
| `test_marketing_copy_has_the_same_shape_in_every_locale` | `lang/{pt_BR,es}/marketing.php` have exactly the keys of `en` |

### `tests/Feature/TayonMediaClientTest.php` (3)

The real `TayonMediaClient` against `https://app.example.test` with faked responses shaped like the ones in [../tayon-integration/CLIENT.md](../tayon-integration/CLIENT.md).

| Test | Covers |
|------|--------|
| `test_me_folders_and_media` | parsing of `me`, `folders`, `media`; Bearer header; query `folder`, `search`, `page`, `ext=jpg,jpeg,png,webp` |
| `test_error_mapping` | 401 → `auth`, 403 `PERMISSION_DENIED` → `permission`, other 403 → `auth`, 429 → `rate_limit` with `Retry-After`, 404 → `unavailable`, 413 → `too_large`, 500 → `error` |
| `test_upload_sends_multipart` | multipart POST with `folder_title`; titles cut to 100 characters |

### `tests/Feature/TayonLaunchTest.php` (19)

The real `TayonLaunchClient` against `Http::fake()` on `https://tayon.example.test/api/v1/free-tools/exchange` (`phpunit.xml` sets `TAYON_APP_URL` and `TAYON_LAUNCH_SECRET=test-launch-secret`). See [../tayon-integration/LAUNCH.md](../tayon-integration/LAUNCH.md).

| Test | Covers |
|------|--------|
| `test_a_new_user_is_created_signed_in_and_connected` | created with name, locale, `created_via`, uid; `tayon_launch` connection active; `connected()` and no hourly limit at once; Bearer secret and code sent once; `no-store` + `no-referrer` headers |
| `test_a_linked_user_is_signed_in_and_the_token_is_replaced` | match by uid even after an email change; token replaced; manual connection kept; own locale kept |
| `test_a_null_key_signs_in_and_keeps_manual_connections` | `integration_key = null` |
| `test_guest_batches_are_claimed` | `wi_guest` batches move to the account |
| `test_an_expired_code_shows_the_friendly_page_without_looping` | 404 → 200 page with "Back to Tayon", no redirect |
| `test_a_malformed_code_never_reaches_tayon` | no HTTP call |
| `test_a_refused_secret_is_logged_as_an_error_without_secrets` | 401 → error log without code or secret |
| `test_tayon_down_shows_the_friendly_page` | connection error |
| `test_a_different_signed_in_user_is_signed_out_first` | |
| `test_the_same_signed_in_unlinked_user_is_linked_without_asking` | |
| `test_a_blocked_user_is_refused`, `test_an_admin_is_never_signed_in_by_the_launch` | refusals |
| `test_an_email_linked_to_another_tayon_login_is_refused` | |
| `test_a_wrong_password_does_not_link`, `test_the_right_password_links` | `/tayon/link` password; key kept encrypted in the session |
| `test_the_email_link_links_in_the_same_session`, `test_the_email_link_does_not_work_in_another_session` | the emailed signed link and its session nonce |
| `test_cancel_leaves_both_accounts_untouched`, `test_the_link_page_without_a_pending_link_is_the_friendly_page` | |

## The skipped EXIF test

`ImageProcessorTest::test_exif_orientation_is_applied` builds a JPEG with `setImageOrientation(Imagick::ORIENTATION_RIGHTTOP)`. On some ImageMagick 7.1 builds the orientation is not written into the saved file, so the fixture has no rotation to correct. The test checks this first and calls `markTestSkipped('ImageMagick did not write the EXIF orientation')` instead of failing. Auto-orientation itself is part of `ImageProcessor::read()` ([../image-processing/PIPELINE.md](../image-processing/PIPELINE.md)); verify it by hand with a real phone photo when changing that code.

## Manual browser checks

Layout and JS (mobile header, drawer, editor, Turnstile modal) are checked by hand with headless Chromium driven over the DevTools Protocol from Node 24, which has `fetch` and `WebSocket` built in (no npm packages).

Keep scripts and screenshots out of the repo. Example `shot.mjs`:

```js
// node shot.mjs <url> <width> <out.png>
import { spawn } from 'node:child_process';
import { writeFileSync } from 'node:fs';
const [url, width = '390', out = 'shot.png'] = process.argv.slice(2);
const port = 9333;
const chrome = spawn('chromium-browser', ['--headless=new', '--no-sandbox', '--disable-gpu',
  `--remote-debugging-port=${port}`, `--user-data-dir=${process.cwd()}/profile`, 'about:blank'], { stdio: 'ignore' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let target;
for (let i = 0; i < 50 && !target; i++) {
  try { target = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((t) => t.type === 'page'); }
  catch { await sleep(200); }
}
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => ws.addEventListener('open', r));
let id = 0; const pending = new Map();
ws.addEventListener('message', (e) => { const m = JSON.parse(e.data); pending.get(m.id)?.(m.result); pending.delete(m.id); });
const send = (method, params = {}) => new Promise((r) => { pending.set(++id, r); ws.send(JSON.stringify({ id, method, params })); });

// a normal browser UA and Accept-Language: HumanCheck::looksScripted() refuses "HeadlessChrome"
await send('Network.setUserAgentOverride', { userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', acceptLanguage: 'en-US,en;q=0.9' });
await send('Emulation.setDeviceMetricsOverride', { width: +width, height: 844, deviceScaleFactor: 2, mobile: +width < 768 });
await send('Page.enable');
await send('Page.navigate', { url });
await sleep(5000); // the theme collapses the sidebar with a transition on narrow screens
const { data } = await send('Page.captureScreenshot', { format: 'png' });
writeFileSync(out, Buffer.from(data, 'base64'));
ws.close(); chrome.kill();
```

```bash
node shot.mjs http://127.0.0.1:8000/ 390 phone.png      # phone
node shot.mjs http://127.0.0.1:8000/ 1366 desktop.png   # desktop
```

Notes:

- Widths that matter: 390 (phone, ≤767px rules), 800 (drawer ≤899px with the full top bar), 1366 (desktop) ([../architecture/FRONTEND.md](../architecture/FRONTEND.md#mobile-header-and-drawer)).
- Use `Runtime.evaluate` (`{ expression, returnByValue: true }`) to read state, click (`document.querySelector('#toggleNavbar').click()`) or toggle the theme (`wlToggleTheme()`) before a screenshot.
- Wait about 5 seconds after navigation: a screenshot taken earlier on a phone width can catch the sidebar mid-collapse.
- Browsers and CDNs cache CSS/JS by `?v=`: bump `asset_version` before judging a CSS change on a hosted site.

### Turnstile test keys

Cloudflare publishes test keys whose widget always passes without a challenge:

| Key | Value |
|-----|-------|
| Site key | `1x00000000000000000000AA` |
| Secret key | `1x0000000000000000000000000000000AA` |

To exercise the Turnstile flows (the converter's human-check modal, the form widget and held submits) in a headless browser, put these two values in your local `.env` as `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY`. Never use the test keys in production. The automated suite does not need them: it fakes `challenges.cloudflare.com` with `Http::fake`.
