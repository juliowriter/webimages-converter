# Tayon Media Client

The PHP side of the Tayon media library API: the `TayonMedia` interface, the real HTTP client `TayonMediaClient` (envelope, error mapping, retries, timeouts), `TayonException`, the demo library `FakeTayonMedia`, and how the container picks one. Read it before you call the API from new code or debug an error message from Tayon.

---

## Binding

`app/Providers/AppServiceProvider.php::register()`:

```php
$this->app->bind(TayonMedia::class, fn () => config('services.tayon.fake')
    ? new FakeTayonMedia
    : new TayonMediaClient(config('services.tayon.api_url')));
```

It is a plain `bind` (a new instance per resolve). Callers type-hint `TayonMedia` (jobs) or use `app(TayonMedia::class)` (`UsesTayonConnection::api()`).

## Interface: `app/Services/Tayon/TayonMedia.php`

Every method takes the user's Integration Key as `$token`.

| Method | Returns |
|---|---|
| `me($token)` | `['account' => ['name'], 'can_read', 'can_upload', 'max_upload_bytes', 'allowed_ext']` |
| `folders($token)` | list of `['uid', 'title', 'count']` |
| `createFolder($token, $title)` | the folder; idempotent (existing title returns that folder) |
| `media($token, ?$folderUid, $search, $page, $perPage = 24)` | `['items' => [...], 'meta' => ['page', 'per_page', 'total', 'last_page']]` |
| `download($token, $uid, $dest, $maxBytes)` | writes the original to `$dest`; returns `['uid', 'filename', 'mime', 'bytes']` |
| `upload($token, $path, $filename, ?$folderUid, ?$folderTitle, ?$title = null)` | the new item |

Item shape: `uid, title, ext, mime, bytes, width?, height?, folder: ?{uid, title}, url, thumb_url?, created_at`. `thumb_url` is always null on the real API; the picker falls back to `url`.

## Real client: `app/Services/Tayon/TayonMediaClient.php`

Constructed with the base URL. All requests use `http($token)`: `Http::baseUrl($baseUrl)->withToken($token)->acceptJson()->timeout(30)`.

| Method | Request | Notes |
|---|---|---|
| `me()` | `GET /api/v1/media/me` | casts the fields; `max_upload_bytes` defaults to 8 MB, `allowed_ext` to `[]` |
| `folders()` | `GET /api/v1/media/folders` | maps `data.folders` |
| `createFolder()` | `POST /api/v1/media/folders` `{title}` | maps `data.folder` |
| `media()` | `GET /api/v1/media?folder=&search=&ext=jpg,jpeg,png,webp&page=&per_page=` | empty `folder`/`search` are dropped (`array_filter`); `ext` is always sent so only convertible images are listed |
| `download()` | `GET /api/v1/media/{uid}/file` | timeout 60 s; streams to `$dest` (Guzzle `sink`); non-2xx → delete `$dest` and `unwrap()` the error; missing file or over `$maxBytes` → delete and throw `too_large`; filename from `Content-Disposition` (`filename*=UTF-8''…` first, then `filename="…"`), else the uid; mime from `Content-Type` |
| `upload()` | `POST /api/v1/media` multipart | timeout 120 s; `file` attached as `image/webp`; fields `folder_uid`, or `folder_title` (only without a uid), and `title`, all clipped; returns `data.item` |
| `static clip(?string)` | — | trims; empty → null; otherwise the first `TITLE_MAX` (100) characters (`mb_substr`) |
| `http($token)` | — | base request (see above) |
| `call($token, $method, $path, $data)` | — | `get`/`post` with `retry(2, 1000, only ConnectionException, throw: false)`, then `unwrap()` |
| `unwrap(Response)` | — | error mapping and envelope (below) |
| `filename(Response)` | — | `Content-Disposition` parser |

`TITLE_MAX = 100`: Tayon caps image and folder titles at 100 characters. `TayonPanel::save()` also cuts a new folder name to 100.

### Retries and timeouts

| Call | Timeout | Retries |
|---|---|---|
| `me`, `folders`, `createFolder`, `media` (`call()`) | 30 s | 2 attempts in total, 1 s apart, only on `ConnectionException` |
| `download` | 60 s | none in the client; `ImportFromTayon` has `tries = 3`, backoff 10/30 s, and releases on rate limits |
| `upload` | 120 s | none in the client; `SaveToTayon` retries a rate-limited file up to 3 times |

A `ConnectionException` that survives becomes `TayonException('Could not reach Tayon. Please try again.', 'network')`.

### Envelope

Tayon answers `{"success": true, "message": "…", "data": {…}}` or `{"success": false, "error": "…", "code": "…"}`. `unwrap()` returns `data` (or `[]`) only when the status is 2xx, the body is JSON and `success === true`.

### Error mapping (`unwrap()`)

Checked in this order:

| Response | Kind | Message |
|---|---|---|
| 401 | `auth` | "Tayon rejected this key. Check that it is an active Integration Key with API access." |
| 403 with `code: PERMISSION_DENIED` | `permission` | "This Tayon key's team member does not have access to this part of the Media library." |
| other 403 | `auth` | same as 401 |
| 429 | `rate_limit` | "Tayon rate limit reached. Please wait a moment."; `retryAfter` = `Retry-After` header, default 10 |
| 404 **without** a `code` | `unavailable` | "The Tayon media library API is not available yet." (the route doesn't exist on that host) |
| 413 | `too_large` | "This file is larger than Tayon accepts." |
| anything else not 2xx, not JSON, or `success !== true` | `error` | Tayon's `error` text if present, else "Tayon returned an unexpected error." |

A 404 **with** a code (`NOT_FOUND`: unknown uid, another account's uid, unreadable file) falls to the last row and shows Tayon's own text, e.g. "Image not found".

## `app/Services/Tayon/TayonException.php`

`RuntimeException` with `public readonly string $kind` (default `error`) and `public readonly int $retryAfter` (default 0).

| Kind | Raised for | Helper | Handled by |
|---|---|---|---|
| `auth` | 401, non-permission 403, fake key "invalid" | `isAuth()` | `TayonPanel::fail()` shows the connect form again; `SaveToTayon` stops |
| `permission` | 403 `PERMISSION_DENIED` | `isPermission()` | `SaveToTayon` stops |
| `rate_limit` | 429 | `isRateLimited()` | `ImportFromTayon` releases (≥ 5 s); `SaveToTayon` sleeps 2–30 s and retries |
| `unavailable` | 404 without code | — | message only |
| `too_large` | 413, download over the limit | — | image/save marked failed |
| `not_found` | fake library only | — | image marked failed |
| `network` | connection failure | — | message only |
| `error` | everything else | — | message only |

## Demo library: `app/Services/Tayon/FakeTayonMedia.php`

Used when `TAYON_MEDIA_FAKE=true` (the tests always do). The panel shows "Demo mode: the Tayon media API is not live yet, so this uses a sample library. Any key works."

- **Keys:** any non-empty key works except `invalid` (case-insensitive), which throws `auth`.
- **`me()`:** account "Demo Store", `can_read`/`can_upload` true, 8 MB, the full extension list.
- **Folders:** `fold_uploads` "Uploads", `fold_landing` "Landing pages", `fold_products` "Products", plus folders created through `createFolder()` (stored in `folders.json`, uid `fold_<slug>`; matching is case-insensitive).
- **Samples:** 10 images (`beach-sunset`, `team-photo`, `city-skyline`, `hero-banner`, `mountain-lake`, `product-shoe`, `product-bag`, `product-watch`, `logo-badge`, `coffee-table`; JPG and PNG, 800–3000 px) generated once with Imagick (plasma fractal + shapes) by `ensureSamples()`, uids `ima_demo0001`…`ima_demo0010`.
- **`media()`:** filters by folder, title substring and the four convertible extensions; pages like the real API.
- **`download()`:** copies the sample; unknown uid → `not_found`; over `$maxBytes` → `too_large`.
- **`upload()`:** over 8 MB → `too_large`; without a folder uid it calls `createFolder()` with the clipped title (default "WebImage"); copies the file to `uploads/ima_<16 random>.webp` and appends it to `uploads.json`. Uploads are listed first in `media()` and are shared by everyone using the demo library.
- **Content:** the constants `FOLDERS` (Uploads, Landing pages, Products…) and `SAMPLES` (name → folder, width, height, extension, hue) define the demo folders and the sample images it draws with Imagick on first use.
- **Storage:** `FakeTayonMedia::dir()` = `services.tayon.fake_dir` (`TAYON_MEDIA_FAKE_DIR`, default `storage/app/fake-tayon`, excluded from deploys).
- **URLs:** `present()` sets `url` and `thumb_url` to `route('fake-tayon', file)`, with `uploads/` written as `uploads-`.

`GET /fake-tayon/{file}` (`FileController::fakeTayon()`, pattern `[a-z0-9_-]+\.(jpg|png|webp)`) serves those files with `Cache-Control: public, max-age=86400`, and returns 404 whenever the fake is off. `robots.txt` disallows `/fake-tayon/`.

## Tests

`tests/Feature/TayonMediaClientTest.php` runs the real client against `Http::fake()` responses shaped like the spec:
- `test_me_folders_and_media`: field mapping, the Bearer header and the `folder`, `search`, `page`, `ext` query.
- `test_error_mapping`: 401 → `auth`, 403 `PERMISSION_DENIED` → `permission`, 403 `FORBIDDEN` → `auth`, 429 → `rate_limit` with `retryAfter` 7, 404 without code → `unavailable`, 413 → `too_large`, 500 → `error`.
- `test_upload_sends_multipart`: multipart POST, `folder_title`, and a 130-character title clipped to 100.

`ConverterFlowTest` drives the fake library end to end.

```bash
php artisan test --filter=TayonMediaClientTest
```
