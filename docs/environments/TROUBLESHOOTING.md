# Troubleshooting

Common symptoms and what fixes them. Check here before debugging a broken page or a stuck queue.

---

## Pages and requests
| Symptom | Cause | Fix |
|---|---|---|
| Every request: "No application encryption key has been specified" | nginx cannot read `.env` | `chown root:nginx .env && chmod 640 .env` |
| 500 on a page, log says `syntax error, unexpected end of file, expecting "elseif"…` in a Blade file | something in the template looks like a Blade directive or component tag, e.g. writing `<x-bot-protection>` inside a JS comment in `scripts.blade.php` | reword it (Blade compiles `<x-…>` anywhere, even in comments); `view:clear` |
| Errors like "Permission denied" writing `storage/framework/…` or `bootstrap/cache` | artisan or tests were run as root and left root-owned files | `chown -R nginx:nginx storage bootstrap/cache`; run artisan as nginx |
| New CSS/JS not visible, old layout on phones | Cloudflare (or the browser) serves the cached `?v=` file | bump the `asset_version` default in `config/app.php`, `config:clear`/`config:cache` |
| PHP change has no effect | OPcache still holds old code | `systemctl restart php-fpm` |
| A Livewire action seems to do nothing | an error the page does not show; the safety net now scrolls to it or toasts it | read the toast or `laravel.log` ([FRONTEND.md](../architecture/FRONTEND.md)) |

## Queue and images
| Symptom | Cause | Fix |
|---|---|---|
| Images stay "Queued" / "Processing" | worker stopped or still on old code | `supervisorctl status 'webimage-queue:*'`, `php artisan queue:restart`; check `/admin/queue` for stuck images and failed jobs |
| A job ran for minutes on large blurs/feathers | Imagick blur with a big sigma on a full-size image | already solved: `ImageProcessor::blur()` downsizes for sigma > 6 ([PIPELINE.md](../image-processing/PIPELINE.md)) |
| Preview took ~19 s for a phone photo | the old `jpeg:size` hint made Imagick decode at 8000×6000 | removed; previews use `sampleImage` then `thumbnailImage` |
| "You reached the limit of N images per hour" | hourly limit (20 guests / 50 accounts) | wait, sign in, or connect Tayon (no limit) ([LIMITS.md](../accounts/LIMITS.md)) |
| `/b/{uuid}` cards show a "deleted" icon and files return 410 | the batch expired and `webimage:prune` deleted the files | expected; start a new batch |

## Bot protection
| Symptom | Cause | Fix |
|---|---|---|
| Uploads refused with 403 from a script or headless browser | user agent looks scripted (curl, python, HeadlessChrome…) or no `Accept-Language` | by design; use a normal browser UA for manual tests |
| Form says "Please confirm you are human" | Turnstile token missing or rejected | the form now holds a click until Cloudflare answers; if Cloudflare cannot load the note says so ([BOT-PROTECTION.md](../security/BOT-PROTECTION.md)) |
| Headless Chrome stays on "Verifying…" | real Turnstile does not pass headless browsers | use Cloudflare's public test keys on a local copy ([TESTING.md](../testing/TESTING.md)) |

## Tayon
Tayon-specific problems (rejected key, view-only member, "Image not found" for old library rows, rate limits): [tayon-integration/TROUBLESHOOTING.md](../tayon-integration/TROUBLESHOOTING.md).

