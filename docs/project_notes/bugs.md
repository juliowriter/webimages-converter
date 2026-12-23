# Bug Log

Bugs found in WebImage and how they were fixed, so the same mistakes are not made twice.

## Entry Template

```markdown
### YYYY-MM-DD - BUG-XXX: Title

**Issue**: What happened (error message, unexpected behavior)
**Root Cause**: Why it happened
**Solution**: How it was fixed
**Prevention**: How to avoid it in the future
```

---

## Entries

### 2026-11-20 - BUG-001: Blur background took 134 seconds
**Issue**: "Fit" with a blurred background made a job run for over two minutes.
**Root Cause**: Imagick blurred the full-size image with a large sigma.
**Solution**: Shrink to 160 px, blur with sigma 4, scale back up (`ImageProcessor::pad`).
**Prevention**: Never blur a full-resolution frame with a large sigma; reuse the downscale approach.

### 2026-11-20 - BUG-002: Feather and blur with sigma 90 stalled the worker
**Issue**: Overlays with a large feather, or a strong blur adjustment, stalled jobs until the timeout.
**Root Cause**: Same cost problem as BUG-001, inside masks and adjustments.
**Solution**: `ImageProcessor::blur()` helper: for sigma > 6 it downsizes, blurs at 6 and upscales.
**Prevention**: Route every blur through `blur()`.

### 2026-11-20 - BUG-003: Editor preview took 19 seconds for a phone photo
**Issue**: `MakePreview` was very slow on 12 MP JPEGs.
**Root Cause**: A `jpeg:size` hint made Imagick decode at 8000×6000 (it upscaled instead of downscaling).
**Solution**: Removed the hint; `preview()` uses `sampleImage` to 2× the target, then `thumbnailImage`.
**Prevention**: Measure preview time on large phone photos after touching `preview()`.

### 2026-11-20 - BUG-004: Root-owned cache files broke the hourly limiter
**Issue**: `Limits::hit` failed with permission errors after running artisan as root.
**Root Cause**: Root-owned directories in `storage/framework/cache`.
**Solution**: `chown -R nginx:nginx storage bootstrap/cache`; run artisan as nginx (`runuser -u nginx -- php artisan …`).
**Prevention**: Always chown after artisan or tests as root.

### 2026-11-20 - BUG-005: Human gate looped forever on 403
**Issue**: The converter's human check kept re-rendering Turnstile.
**Root Cause**: A 403 from `/human-check` (scripted UA) was treated as a retryable failure.
**Solution**: Stop on 403 and show the failure text (`humanGate` in `public/js/webimage.js`).
**Prevention**: Distinguish "blocked" from "try again" in client retry loops.

### 2026-11-21 - BUG-007: Mobile header CSS not applied after deploy
**Issue**: Phones kept the old crowded header after the change was live.
**Root Cause**: Cloudflare cached `webimage.css?v=9`; the version comes from `config/app.php` `asset_version`, not from `head.blade.php`.
**Solution**: Bumped the `asset_version` default.
**Prevention**: Bump `asset_version` with every CSS/JS change.

### 2026-11-21 - BUG-008: Blade component tag inside a JS comment broke every page
**Issue**: 500 on all pages: `syntax error, unexpected end of file, expecting "elseif"` in `scripts.blade.php`.
**Root Cause**: A comment mentioned `<x-bot-protection>`; Blade compiles component tags even inside `<script>` comments.
**Solution**: Reworded the comment.
**Prevention**: Never write `<x-…>`, `@if` and similar in comments inside Blade files.

### 2026-11-21 - BUG-009: Clicking a form button before Turnstile answered did nothing useful
**Issue**: Sign in / Create account / Send reset link clicked early failed with an easy-to-miss "Please confirm you are human".
**Root Cause**: The form was sent without a token.
**Solution**: `window.wiTurnstile` holds the submit, shows a "checking…" note and resubmits when the token arrives; shows an error if Cloudflare cannot load. Error text forced red on the dark theme; Livewire safety net scrolls to or toasts errors.
**Prevention**: Any new protected form uses `<x-bot-protection>` inside the `<form>`, above the button.

### 2026-11-21 - BUG-010: Turnstile ran again on every form submit
**Issue**: A wrong password made Cloudflare run the challenge again; the widget showed on every form.
**Root Cause**: Forms always verified and reset the widget, ignoring the session's human flag.
**Solution**: `ProtectsForm::passesBotCheck` returns early when `HumanCheck::isHuman()`; the widget renders only when `HumanCheck::required()`; no reset after a pass.
**Prevention**: Covered by `BotProtectionTest::test_turnstile_runs_once_per_session_and_the_widget_then_disappears`.

### 2026-11-21 - BUG-011: Low-contrast field icons and faint text on sign-in pages
**Issue**: Name/email/password icons were invisible; muted text and legal links were faint on the light theme.
**Root Cause**: Theme defaults (pale circle, pale grey) on the auth gradient.
**Solution**: Accent-coloured icons in both themes, darker muted text, solid backing for the top bar and legal links on light.
**Prevention**: Screenshot new screens in both themes ([TESTING.md](../testing/TESTING.md)).

### 2026-11-21 - BUG-012: Expired batch cards showed an endless spinner
**Issue**: `/b/{uuid}` of a purged batch showed loading spinners forever.
**Root Cause**: The thumbnail fell through to the "still processing" branch.
**Solution**: A "deleted" (`mdi-timer-off`) icon when the batch is purged.
**Prevention**: Handle the purged state in every view that shows files.

### 2026-11-25 - BUG-013: "Convert again" implied every image would be converted again
**Issue**: After a conversion the button read "Convert again", although Convert only queues new images and images whose settings changed; with nothing to do it was still enabled.
**Root Cause**: The label only looked at whether some image was done, not at what `convert()` would queue.
**Solution**: `Converter::pendingWork()` lists the images Convert would queue (`new` / `changed`); `convert()` and `render()` share it, and the button names the work ("Convert 1 new image", "Apply the new settings to 2 images", "All images converted", disabled) with a hint line under it.
**Prevention**: A label that promises an action comes from the same code as the action. Covered by `ConverterFlowTest::test_convert_button_says_what_will_be_converted`.

### 2026-11-25 - BUG-014: Queue `retry_after` (90 s) shorter than the job timeouts
**Issue**: A conversion over 90 s or a long Save to Tayon could be handed to a second worker while the first still ran (double work, double uploads, false failures).
**Root Cause**: The database queue's `retry_after` kept Laravel's default of 90 s while `ProcessImage` allows 120 s and `SaveToTayon` 600 s.
**Solution**: `retry_after` default 660 s in `config/queue.php`.
**Prevention**: `retry_after` stays above every job `$timeout`; `ConverterFlowTest::test_queue_retry_after_is_longer_than_every_job_timeout` fails otherwise.
