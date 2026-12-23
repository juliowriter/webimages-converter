# Tayon Integration Troubleshooting

Known problems with connecting, picking, importing and saving to the Tayon media library, with the message users see, the cause and the fix. Read it when a user reports a Tayon error or when you switch between the demo library and the real API.

---

## Where to look

| What | Where |
|---|---|
| Error shown in the panel | `tayonError` (connect form or red alert in the modal) |
| A failed import | `images.status = failed`, `images.error` (shown on the file card; admin batch detail) |
| A save run | cache key `tayon-save:{batch uuid}` (`total`, `done`, `failed`, `error`, `finished`) |
| Job failures | `failed_jobs` (admin → Queue) and the worker log |
| Which backend is active | `php artisan tinker --execute="echo get_class(app(App\Services\Tayon\TayonMedia::class));"` |

## Problems

| Symptom (user-facing text) | Cause | Fix |
|---|---|---|
| "Tayon rejected this key. Check that it is an active Integration Key with API access." on *Connect* | 401 or a non-permission 403: the key is unknown, revoked, expired, not an Integration Key, a team member's key without API access, or a key of **another white label** | The user creates a new key in Tayon under *Profile → Integration keys* on the same white label as `TAYON_MEDIA_API_URL` (`app.tayon.ai` on prod) |
| Same message later, on a saved connection | The saved key was revoked in Tayon. `bootConnection()` gets a 401, calls `TayonSession::rejected()` and the panel shows the connect form; `TayonSession::connected()` re-checks the key with `me()` at most every 10 minutes, so the key stops counting as connected (hourly limit and human check come back) | Remove the connection on `/account` and connect with a new key |
| Save view shows "This Tayon key can only view the Media library. Ask the account owner for editor access, or use another key." | `GET /me` returned `can_upload: false`: the key's team member has only *view* on the Media library page | Owner grants *editor* on the Media library, or the user connects the owner's key. Picking still works |
| Save stops with "This Tayon key's team member does not have access to this part of the Media library." | A write returned `403 PERMISSION_DENIED` (permission changed after connect). `SaveToTayon` stops the run; the files not uploaded count as failed | Same as above |
| "Tayon rate limit reached. Please wait a moment." | 429. Tayon limits each key to 120 GETs/min (`media-api`) and 30 POSTs/min (`media-api-write`). Fast paging or big saves hit it | Imports release and retry after `Retry-After` (≥ 5 s, 3 tries); saves sleep 2–30 s and retry each file up to 3 times. If it persists, wait a minute |
| An imported image shows **"Image not found"** and is marked failed | Tayon has the library entry but not the file (some old entries) | Only that image fails, the rest of the batch continues; the user can upload the file to Tayon again |
| "The Tayon media library API is not available yet." | 404 **without** a `code`: the `/api/v1/media` routes don't exist on `TAYON_MEDIA_API_URL` (wrong host) | Check `TAYON_MEDIA_API_URL`; `curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' $URL/api/v1/media/me` must give 401, not 404 |
| "This Tayon image is too large to import." | The original is over `TAYON_MEDIA_MAX_MB` (default 8 MB) | Raise `TAYON_MEDIA_MAX_MB` if needed (Tayon's own limit is also 8 MB) |
| "This file is larger than Tayon accepts." on save | 413: a WebP output is over Tayon's `max_upload_bytes` (8 MB) | Lower the output size/quality, or save only the main size |
| "Could not reach Tayon. Please try again." | Connection failure (after 2 attempts for API calls) | Check the network from the server to the Tayon host |
| A title or folder name is cut | Tayon caps image and folder titles at **100 characters**; `TayonMediaClient::clip()` and `TayonPanel::save()` cut them to 100 before sending | Expected behaviour |
| "Wait until the Tayon images finish importing." on *Convert* | Some images are still `importing` | Check that the queue worker runs (`supervisorctl status 'webimage-queue:*'`); imports run on the `previews` queue |
| Save progress stuck on "Saving to Tayon…" | The `SaveToTayon` job is not running (worker down) or the cache entry is lost | Restart the worker; the user can press *Save* again (already saved files are uploaded again) |
| Picker thumbnails load slowly | `thumb_url` is null on the real API, so the picker loads each full `url` | Expected until Tayon ships thumbnails |
| The yellow "Demo mode" note appears in production | `TAYON_MEDIA_FAKE=true` | Switch to real (below) |
| Any key works | Demo library (`FakeTayonMedia`): only `invalid` is rejected | Switch to real (below) |

## Switching between the demo library and the real API

The binding is read when `TayonMedia` is resolved, so web requests and queue workers both follow the config, but cached config and running workers must be refreshed.

```bash
# in .env
TAYON_MEDIA_FAKE=false                          # true = demo library
TAYON_MEDIA_API_URL=https://app.tayon.ai

php artisan config:cache       # when you cache the config
php artisan queue:restart
```

Notes:
- Images picked from the demo library carry demo uids (`ima_demo0001`…); after switching to real, their import fails. Start a new batch.
- A guest's session key and saved connections from demo mode (any text) are rejected by the real API; users connect again.
- The demo files live in `services.tayon.fake_dir` (`TAYON_MEDIA_FAKE_DIR`, default `storage/app/fake-tayon`) and are not in the repository. `/fake-tayon/{file}` returns 404 when the fake is off.

## Checking the real API by hand

```bash
# 401 = route exists, key refused (good when testing without a key)
curl -s -H 'Accept: application/json' https://app.tayon.ai/api/v1/media/me
# with a key (never paste keys into docs, tickets or logs)
curl -s -H 'Accept: application/json' -H "Authorization: Bearer $KEY" https://app.tayon.ai/api/v1/media/me
```

Requests, response shapes and the error mapping are in [CLIENT.md](CLIENT.md).
