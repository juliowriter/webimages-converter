# Security

Bot and spam protection on actions (Turnstile, honeypot, heuristics), email validation on sign-up, and how users' files, sessions and Tayon keys are protected.

## Documents

| Document | Description |
|----------|-------------|
| [BOT-PROTECTION.md](BOT-PROTECTION.md) | `Turnstile` (off without keys, fails open, action check), `ProtectsForm` + `<x-bot-protection>` (honeypot `website`, min fill time, one pass per session), `HumanCheck` (TTL, `isHuman`, `looksScripted` UA list, `logBlocked`), `wiTurnstile` held submit and `wiLoadTurnstile`, the converter's `humanGate` and `POST /human-check`, `UploadController` checks, the Livewire error safety net, why crawlers are never challenged |
| [EMAIL-VALIDATION.md](EMAIL-VALIDATION.md) | `EmailValidator`: contact-api `/api/validate-email` (`TAYON_EMAIL_API_KEY`, 1 credit per check) then the local port (typo domains + suggestion, `disposable_domains.txt`, syntax, MX and suspicious MX hosts, `webimage.email_mx_check`); how `Register` turns the result into messages |
| [DATA-PROTECTION.md](DATA-PROTECTION.md) | Encrypted sessions, encrypted `tayon_connections.token`, `ShouldBeEncrypted` Tayon jobs, file ownership checks (404/410), guest cookie, retention and `webimage:prune`, web root `public/`, `.env` permissions, rules for secrets and logs |

## Quick Reference
- Turnstile keys: `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY`; empty = Turnstile off (heuristics still run).
- A pass lasts 180 minutes in the session (`HumanCheck::TTL_MINUTES`); signed-in users and a connected Tayon key always count as human.
- Blocked attempts: `bot-check: blocked` in `storage/logs/laravel.log`; Cloudflare rejections: `turnstile: rejected` in the default log.
- Never challenge page views; `BotProtectionTest::test_public_pages_never_load_turnstile` guards it.
- Files: not owner → 404, purged → 410; guests keep files 1 h, accounts 24 h.
