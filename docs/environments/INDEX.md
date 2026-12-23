# Environments

Setting up and running WebImage on a server.

## Documents

| Document | Description |
|----------|-------------|
| [SETUP.md](SETUP.md) | PHP/Imagick/WebP requirements, file permissions, and every `.env` key with its production value |
| [OPERATIONS.md](OPERATIONS.md) | Queue worker (supervisor example), scheduler (`webimage:prune`, failed-job pruning), artisan commands, logs, email, Turnstile, what to do after a deploy |
| [TROUBLESHOOTING.md](TROUBLESHOOTING.md) | Symptom → cause → fix for pages, queue/images and bot protection |

## Quick Reference
- After code changes: `php artisan queue:restart`.
- After running artisan as root: `chown -R nginx:nginx storage bootstrap/cache`.
- CSS/JS change → bump `asset_version` in `config/app.php`.
