# Tayon Integration

What the Tayon integration does for users and how it is wired: connecting with an Integration Key, picking images from the Tayon media library, saving the WebP results back into a folder, saved connections, and the no-hourly-limit perk. Read it before you change `TayonPanel`, `UsesTayonConnection`, `TayonSession` or the Tayon jobs.

---

## What users get

| Feature | How it looks |
|---|---|
| **Connect** | "From Tayon" (files card) or "Save to Tayon" (results card) opens a modal; the user pastes a Tayon **Integration Key** (created in Tayon under *Profile → Integration keys*) and presses *Connect* |
| **Pick** | Folders on the left, search by name, 24 images per page (JPG, PNG and WebP only), multi-select, *Add to batch* |
| **Save** | Choose an existing folder or type a new folder name (default "WebImage"); optionally also save the extra srcset sizes; progress bar while the queue uploads |
| **No hourly limit** | While a key is connected, `Limits::perHour()` returns null (`webimage.limits.tayon_per_hour`). The converter shows "No hourly limit: your Tayon account is connected." |
| **Counts as human** | `HumanCheck::isHuman()` is true when `TayonSession::connected()`, so a connected guest skips Turnstile ([../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md)) |
| **Saved connections** | Signed-in users can save keys (encrypted) and switch between them; managed on `/account` |

The library belongs to the Tayon root (billing) account of the key. A team member's key with view-only access to the Media library can pick but not save. The API calls and the PHP client are described in [CLIENT.md](CLIENT.md).

## Components

| File | Role |
|---|---|
| `app/Livewire/TayonPanel.php` + `resources/views/livewire/tayon-panel.blade.php` | The modal: connect, pick, save |
| `app/Livewire/Concerns/UsesTayonConnection.php` | Connect / use saved connection / disconnect, shared state |
| `app/Support/TayonSession.php` | Which key this browser uses |
| `app/Models/TayonConnection.php` | Saved keys (`tayon_connections`) |
| `app/Livewire/Converter.php` | `addFromTayon()` creates `importing` images; `refreshState()` re-renders on `tayon-connected` / `tayon-saved` |
| `app/Jobs/ImportFromTayon.php`, `app/Jobs/SaveToTayon.php` | Queue work ([../image-processing/JOBS.md](../image-processing/JOBS.md)) |
| `app/Services/Tayon/*` | `TayonMedia` interface, real client, demo library ([CLIENT.md](CLIENT.md)) |
| `app/Livewire/Account/Profile.php` | Lists and removes saved connections |

`<livewire:tayon-panel :batch-uuid="$batchUuid" />` is embedded at the end of `livewire/converter.blade.php`. The converter opens it with `Livewire.dispatch('tayon-open', { mode: 'pick' })` or `{ mode: 'save', batch: '<uuid>' }`.

## Which key is active: `App\Support\TayonSession`

| Constant | Session key | Meaning |
|---|---|---|
| `KEY` | `tayon_token` | a key kept only in this session (guests, or accounts that unticked "Save this connection") |
| `CONNECTION` | `tayon_connection_id` | the saved connection chosen in this session |
| `OFF` | `tayon_off` | the user pressed *Disconnect*: don't fall back to a saved connection |
| `VERIFIED` | `tayon_verified` | `['h' => sha1(token), 'at' => time]` of the last key Tayon accepted |
| `VERIFY_EVERY` | — | `600`: seconds between two checks of the active key |

| Method | Behaviour |
|---|---|
| `token(): ?string` | 1) the session key if set; 2) null for guests or when `tayon_off` is set; 3) the saved connection `tayon_connection_id` of this user, else the user's connection with the latest `last_used_at`; returns its decrypted `token` |
| `connected(): bool` | false without `token()`. True when `VERIFIED` matches the token and is younger than 10 minutes. Otherwise calls `me()`: success → `verified()`, true; an `auth` error → `rejected()`, false; any other `TayonException` (Tayon unreachable, rate limit) → true, the key keeps counting. A revoked key therefore stops lifting the hourly limit and the human check within 10 minutes |
| `verified($token)` | stores `VERIFIED` for this token; called by `connected()`, `UsesTayonConnection::bootConnection()` and `connect()` after a successful `me()` |
| `rejected()` | `forget()` and clears `VERIFIED`: Tayon refused the active key, stop using it in this session |
| `useKey($token)` | stores the session key, clears `CONNECTION` and `OFF` |
| `useConnection($id)` | clears the session key and `OFF`, stores `CONNECTION` |
| `forget()` | clears the key and `CONNECTION`, sets `OFF = true` |

A signed-in user with at least one saved connection is therefore connected by default on every new session, until they press *Disconnect*. The session is encrypted ([../security/DATA-PROTECTION.md](../security/DATA-PROTECTION.md)).

## `UsesTayonConnection` (trait)

Public state: `tokenInput`, `saveToken` (default true), `label`, `connected`, `accountName`, `tayonError`, `canUpload` (default true).

| Method | Behaviour |
|---|---|
| `api(): TayonMedia` | resolves the bound implementation (real or fake) |
| `bootConnection()` | if `TayonSession::token()` exists, calls `me()`: `TayonSession::verified()`, sets `connected`, `accountName`, `canUpload`; on `TayonException` sets `connected = false` and `tayonError`, and on an `auth` error also calls `TayonSession::rejected()` |
| `connect()` | validates `tokenInput` (required, 10–200 chars); calls `me()` (error → on `tokenInput`), then `TayonSession::verified()`; signed in + `saveToken` → creates a `tayon_connections` row (label = typed label, else the Tayon account name, else "Tayon account") and `useConnection()`; otherwise `useKey()`. Clears `tokenInput`, dispatches `tayon-connected`, calls `afterConnect()` |
| `useConnection(int $id)` | only the user's own connection; updates `last_used_at`, `TayonSession::useConnection()`, `bootConnection()`, then `afterConnect()` |
| `disconnect()` | `TayonSession::forget()`, clears state, dispatches `tayon-connected` |
| `afterConnect()` | empty hook, overridden by `TayonPanel` |
| `savedConnections()` | the user's connections ordered by label, or an empty collection for guests |

The key is never sent back to the browser: after `connect()` only `accountName` and `canUpload` remain in component state.

## `TayonPanel` (Livewire component)

State: `#[Locked] batchUuid`, `mode` (`pick`/`save`), `open`, picker (`folders`, `folder`, `search`, `page`, `items`, `meta`, `selected` uid → item), save (`saveFolder`, `newFolder` = "WebImage", `allSizes`, `saving`, `saveState`), `fake` (= `services.tayon.fake`, shows the yellow demo-mode note).

| Method | Behaviour |
|---|---|
| `mount(?string $batchUuid)` | stores the batch, reads `fake` |
| `openPanel($mode, $batch)` | `#[On('tayon-open')]`: sets mode (default `pick`), optional batch, opens, `bootConnection()`, `afterConnect()` when connected; in save mode loads `saveState` from the cache key `tayon-save:{uuid}` and sets `saving` when a save is unfinished |
| `close()` | closes and clears the selection |
| `afterConnect()` | `loadFolders()`, plus `loadItems()` in pick mode |
| `loadFolders()` | `folders()`; preselects the folder titled "WebImage" as `saveFolder` |
| `loadItems()` | `media(token, folder, search, page, 24)`; no token → `connected = false` |
| `fail(TayonException)` | shows the message; an `auth` error also sets `connected = false` (the connect form comes back) |
| `setFolder(?uid)` | filter by folder (null = all), page 1 |
| `updatedSearch()` | search is `wire:model.live.debounce.400ms`; resets to page 1 |
| `goPage(int)` | clamps to `1..meta.last_page` |
| `toggle(uid)` | select/deselect; keeps only `uid, title, ext, bytes, width, height, thumb_url, url` |
| `addSelected()` | dispatches `tayon-picked` with the items to `Converter::addFromTayon()`, closes |
| `save()` | requires an owned batch and a token; `canUpload` false → "This Tayon key can only view the Media library…"; needs a folder or a new folder name; collects `outputs` ids (main output only unless `allSizes`, with a file path); none → "There are no converted files to save."; writes the initial state to the cache (1 h) and dispatches `SaveToTayon` with the folder uid, or the new folder title cut to 100 characters |
| `pollSave()` | `wire:poll.1s` while saving: reads the cache; when `finished`, stops and dispatches `tayon-saved` |
| `render()` | passes `connections` (saved connections) to the view |

## Saved connections: `tayon_connections`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `user_id` | FK users | cascade on delete |
| `label` | string | shown on buttons and the Account page |
| `token` | text | `encrypted` cast, `$hidden` |
| `last_used_at` | timestamp, nullable | picks the default connection |
| `created_at`, `updated_at` | timestamps | |

`TayonConnection::maskedToken()` returns `••••` + the last 4 characters. On `/account` ("Tayon connections" card) each connection shows label, masked key and "Last used …", with *Remove* (`Profile::removeConnection($id)`, which also forgets `tayon_connection_id` when it was the active one). More on the schema: [../database/SCHEMA.md](../database/SCHEMA.md).

## View-only keys (`can_upload`)

`GET /me` returns `can_upload = false` for a team member who only has *view* on the Media library page. Then:
- `canUpload` is false; the save view shows a lock warning instead of the form, and `save()` refuses with the same text;
- picking still works;
- if Tayon answers a write with `403 PERMISSION_DENIED`, the client throws a `permission` error and `SaveToTayon` stops the whole run (the files not uploaded count as failed).

## Import and save (queue, high level)

- **Import:** `Converter::addFromTayon(items)` refuses while the batch is busy ("Wait until the conversion finishes to add more images."), starts a new batch when the current one is purged, then creates one `images` row per item (`source = tayon`, `status = importing`, `tayon_media_uid`, name from title + ext, up to the batch's free room) and dispatches `ImportFromTayon(imageId, token)` on the `previews` queue. The job downloads the original (limit `services.tayon.max_download_mb`, env `TAYON_MEDIA_MAX_MB`, default 8), probes it, renames it into `src/`, sets `pending` and queues `MakePreview`. A rate limit releases the job (up to 3 tries); other errors mark that image `failed` with the message. `convert()` waits while any image is still `importing`.
- **Save:** `SaveToTayon(batchUuid, outputIds, token, folderUid, folderTitle)` on the `default` queue uploads outputs one by one, reuses the folder uid returned by the first upload, writes `outputs.tayon_saved_uid` / `tayon_saved_at`, and keeps progress in the cache (`tayon-save:{uuid}`: `total`, `done`, `failed`, `error`, `finished`). A rate limit sleeps and retries up to 3 times per file; `auth`/`permission` errors stop the run and count every file not uploaded as failed (`failed = total − done`), so the progress bar ends at 100%.

Both jobs implement `ShouldBeEncrypted` because they carry the key. Details: [../image-processing/JOBS.md](../image-processing/JOBS.md).

## Configuration

`config/services.php` → `tayon`:

| Key | Env | Default | Meaning |
|---|---|---|---|
| `api_url` | `TAYON_MEDIA_API_URL` | `https://app.tayon.ai` | base URL of the media API |
| `fake` | `TAYON_MEDIA_FAKE` | false | true = demo library `FakeTayonMedia` |
| `max_download_mb` | `TAYON_MEDIA_MAX_MB` | 8 | biggest original that `ImportFromTayon` accepts |
| `fake_dir` | `TAYON_MEDIA_FAKE_DIR` | `storage/app/fake-tayon` | where the demo library lives (the tests use a temp dir) |

`phpunit.xml` sets `TAYON_MEDIA_FAKE=true`, so the tests always use the demo library.

After changing these: `php artisan config:cache` (production) and `php artisan queue:restart`. A key works only on the host of its white label.
