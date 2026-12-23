# Operations

Day-to-day running of WebImage: the queue worker, the scheduler, artisan commands, logs, email and Turnstile settings. Read it when something must be restarted, checked or configured on a running server. Examples use `nginx` as the web server user.

---

## Queue worker
Example supervisor program:

```ini
[program:webimage-queue]
command=/usr/bin/php -d memory_limit=512M /path/to/webimage/artisan queue:work database --queue=previews,images,default --sleep=2 --tries=2 --timeout=130 --memory=512 --max-jobs=200
user=nginx            ; files it writes stay writable for PHP-FPM
numprocs=1            ; raise it to convert more images at once
process_name=%(program_name)s_%(process_num)02d
stopwaitsecs=140      ; longer than --timeout so a job can finish
```
- Queues in priority order: `previews` (editor previews and Tayon imports), `images` (conversions), `default` (saves to Tayon). Jobs: [JOBS.md](../image-processing/JOBS.md).
- Imagick is capped per process by `config/webimage.php` (`imagick_memory` 256 MB, `imagick_map` 512 MB).

```bash
supervisorctl status 'webimage-queue:*'
php artisan queue:restart            # after ANY code change; supervisor starts the workers again
supervisorctl restart 'webimage-queue:*'
runuser -u nginx -- php artisan queue:failed     # list failed jobs (also on /admin/queue)
runuser -u nginx -- php artisan queue:retry all
```

## Scheduler
Cron, every minute: `cd /path/to/webimage && php artisan schedule:run` as the web server user. The schedule (`routes/console.php`):

| Command | When | Does |
|---|---|---|
| `webimage:prune` | every 10 minutes, without overlapping | first releases stuck work: in batches `queued`/`processing` not updated for 6 h, images `queued`/`processing` not updated for 6 h become `failed` ("The image could not be processed.") and `refreshTotals()` runs, so the batch leaves the busy state and can expire. Then deletes the files of expired batches (not queued/processing), sets `images.path_original` and `outputs.path` to null and `batches.purged_at`; deletes empty drafts older than a day through Eloquent (`Batch::deleting` removes their folders); deletes work folders with no live batch older than an hour. Rows stay for history and stats. Prints "Released N stuck images, purged N batches, deleted N empty drafts and N orphan folders." |
| `queue:prune-failed --hours=168` | daily | drops failed jobs older than 7 days |

Retention (1 h guests, 24 h accounts, from the last upload or conversion): [LIMITS.md](../accounts/LIMITS.md).

## Artisan commands
Run artisan as the web server user (`runuser -u nginx -- php artisan …`). If you ran it as root, finish with `chown -R nginx:nginx storage bootstrap/cache`.

| Command | Use |
|---|---|
| `webimage:make-admin {email} {--name=} {--password=}` | create or promote an admin (sets `is_admin`, `status=active`); prints a generated password when it creates the user |
| `webimage:prune` | run the cleanup now |
| `config:clear` / `config:cache` | after `.env` or config changes |
| `view:clear` | after Blade changes if a page shows stale markup |
| `queue:restart` | after code changes |
| `test` | the suite ([TESTING.md](../testing/TESTING.md)) |

## Logs
| Log | What |
|---|---|
| `storage/logs/laravel.log`, `laravel-YYYY-MM-DD.log` | app errors; `bot-check: blocked` (action, reason, IP, UA); `turnstile: rejected` |

## Email (Rexset)
- All mail is sent by `app/Services/RexsetMailer.php` through `POST {REXSET_EMAIL_API_URL}/send.php` with the `X-API-Key` header, from `MAIL_FROM_ADDRESS`.
- Sent today: the password-reset email and the Tayon account-link confirmation. Without a key nothing is sent and a warning is logged.

## Turnstile
Create a widget in "Managed" mode for your hostname and put its keys in `.env` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`). Empty keys switch Turnstile off; the honeypot, timing and user-agent checks still run ([BOT-PROTECTION.md](../security/BOT-PROTECTION.md)).

## After deploying new code
- `php artisan queue:restart`, and restart (not reload) PHP-FPM so OPcache drops old files.
- With SELinux enforcing, `storage/` and `bootstrap/cache` need `httpd_sys_rw_content_t`.
- The web server user must be able to read `.env`, or every request fails with "No application encryption key".
