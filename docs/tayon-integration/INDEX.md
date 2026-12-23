# Tayon Integration

Connecting a Tayon account with an Integration Key to pick images from the Tayon media library and save WebP results back, including the API client and the demo library.

## Documents

| Document | Description |
|----------|-------------|
| [ABOUT.md](ABOUT.md) | User features (connect, pick, save, no hourly limit), `TayonPanel` every method, `UsesTayonConnection`, `TayonSession` (session key vs saved connection, `token()`, `connected()`), `tayon_connections` and the Account page, view-only keys (`can_upload`), import/save jobs at a high level, `services.tayon` config |
| [CLIENT.md](CLIENT.md) | `TayonMedia` interface, `TayonMediaClient` every method (envelope, error mapping 401/403/429/404/413, 100-char title clip, retries, timeouts), `TayonException` kinds, `FakeTayonMedia` demo library and `/fake-tayon/{file}`, the container binding |
| [LAUNCH.md](LAUNCH.md) | Tayon Apps → Image Converter: `/tayon/connect` code exchange, find/create/confirm-once user, automatic `tayon_launch` connection made active in `TayonSession`, guest claim, `/tayon/link` (password or emailed link), refusals (blocked, admin), friendly failure page, `TAYON_APP_URL`/`TAYON_LAUNCH_SECRET` |
| [TROUBLESHOOTING.md](TROUBLESHOOTING.md) | Rejected keys, revoked saved connections, view-only members, rate limits, "Image not found" for legacy library rows, API not available, size limits, title clipping, switching demo/real |

## Quick Reference
- API: `https://app.tayon.ai` (`TAYON_MEDIA_API_URL`). `TAYON_MEDIA_FAKE=true` uses the demo library; the tests always do.
- Auth: `Authorization: Bearer <Integration Key>`; keys are stored encrypted (`tayon_connections.token`) or in the encrypted session.
- Tayon limits: 120 GET / 30 POST per minute per key; files up to 8 MB; titles up to 100 characters.
- A connected key removes the hourly conversion limit and counts as a human check.
