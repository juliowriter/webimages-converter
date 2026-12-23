# Architectural Decision Records

Decisions that shaped WebImage, with the reason for each.

## Entry Template

```markdown
### ADR-XXX: Decision Title

**Date**: YYYY-MM-DD | **Status**: Accepted | Superseded by ADR-XXX

**Context**: Why this decision was needed
**Decision**: What was decided
**Alternatives Considered**: Other options that were rejected
**Consequences**: Impact of this decision
```

---

### ADR-001: Convert on the server, in a queue
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Conversions need Imagick with overlays, ICC handling and target-size encoding; PHP-FPM usually has a 128 MB memory limit.
**Decision**: Images are never decoded in a web request. Uploads only read the header; previews and conversions run in a database-queue worker (`previews,images,default`) with 512 MB.
**Alternatives Considered**: In-browser conversion (no overlays parity, weak on phones); synchronous conversion (FPM memory).
**Consequences**: The UI polls; a worker must always run; code changes need `queue:restart`.

### ADR-002: Same stack and look as the other free Tayon tools
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Tayon's free tools should feel like one family and be cheap to maintain.
**Decision**: Laravel 12 + Livewire 3, Tayon theme (Bootstrap 4), no JS build step, same auth/admin/SEO/promo skeleton as the other tools.
**Consequences**: Fixes made in one tool can be ported to the others almost verbatim.

### ADR-003: Tiered limits and retention
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Keep the tool free and fast; reward sign-ups and Tayon customers.
**Decision**: Guests 10 files × 15 MB, 20 images/hour, files kept 1 h. Accounts 50 × 25 MB, 50/hour, 24 h. A connected Tayon account has no hourly limit. Values in `config/webimage.php`.
**Consequences**: `webimage:prune` every 10 minutes; rows kept for history/stats.

### ADR-004: Guest ownership by cookie
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Accounts are optional, but files must stay private.
**Decision**: A `wi_guest` cookie token owns guest batches; on login/sign-up `GuestClaim` moves them to the account.
**Consequences**: Every file route checks `isOwnedByVisitor()`; admins pass everywhere.

### ADR-005: Bot protection on actions only
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Stop abuse without hurting SEO or AI crawlers.
**Decision**: Turnstile + honeypot + minimum form time + scripted-UA block, only on uploads, conversions and auth forms. The Turnstile script is injected on demand, never in page HTML. One pass counts for 3 hours per browser session (forms and converter alike); signed-in users and Tayon-connected visitors count as human.
**Consequences**: Crawlers get plain 200 pages; `BotProtectionTest` guards that pages never load Turnstile.

### ADR-006: Email validation through the Tayon API
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Filter disposable/typo/invalid addresses the same way Tayon does.
**Decision**: Call contact-api `/api/validate-email`; fall back to a PHP port of the same rules when the key is missing or the API fails.
**Consequences**: 1 Tayon credit per sign-up check.

### ADR-007: All email through Rexset
**Date**: 2026-11-20 | **Status**: Accepted
**Decision**: `RexsetMailer` posts to the Rexset API from `webimage-notifications@tayon.app`; no SMTP.

### ADR-008: Tayon media library through an Integration Key API
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: Users pick from and save to their Tayon media library.
**Decision**: Use `/api/v1/media` (me, folders, list, file, upload), authenticated with the user's Tayon Integration Key. A `FakeTayonMedia` demo library stands in when `TAYON_MEDIA_FAKE=true`.
**Consequences**: Keys live in the session or encrypted in `tayon_connections`; jobs carrying keys are `ShouldBeEncrypted`.

### ADR-009: Encrypted sessions
**Date**: 2026-11-20 | **Status**: Accepted
**Context**: A guest's Tayon key is kept in the session.
**Decision**: `SESSION_ENCRYPT=true` everywhere.

### ADR-011: Tayon launch with confirm-once linking
**Date**: 2026-11-25 | **Status**: Accepted
**Context**: Tayon's Apps menu opens WebImage signed in.
**Decision**: `/tayon/connect` exchanges a one-time code server to server; users are linked by `tayon_account_uid`. An existing unlinked account with the same email confirms once (password or same-session emailed link). Blocked users and admins are never signed in by the launch. The automatic key is saved as the `tayon_launch` connection and made active in `TayonSession` right away.
**Consequences**: A Tayon login can't take over a password account; admins always use their password. See [../tayon-integration/LAUNCH.md](../tayon-integration/LAUNCH.md).

### ADR-012: Open source under AGPL-3.0, published as an export
**Date**: 2026-12-23 | **Status**: Accepted
**Context**: WebImage is a free tool; publishing the code lets others check, self-host and improve it.
**Decision**: AGPL-3.0-or-later. The public repository is a filtered export of the internal one, without server details. Only freely redistributable front-end libraries: stock Bootstrap 4.6.2, official MDI and our own `public/css/theme.css`.
**Consequences**: Accepted pull requests are applied in the internal repository and appear with the next update.
