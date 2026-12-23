# Converter

The converter tool itself: the user flow for guests and accounts, the `Converter` Livewire component, uploads and file serving, storage layout, presets and the "My images" history page.

## Documents

| Document | Description |
|----------|-------------|
| [ABOUT.md](ABOUT.md) | User flow: where the converter is embedded (home, use-case pages, `/b/{uuid}`), upload → preview → settings → convert → results, ZIP, Copy HTML snippet, Save to Tayon, batch statuses, expiry and the purged state, the `/history` page (`History\Index`) |
| [COMPONENT.md](COMPONENT.md) | `app/Livewire/Converter.php` reference: every property and method, `settingsLocked()`, `pendingWork()` and `convert()` step by step, the convert button labels, events (`tayon-picked`, `tayon-open`, `wi-edit`, `wi-human-needed`, `toast`), polling, locked/purged/busy states, the view layout, `partials/editor`, `partials/picture-snippet`, the human-check modal and `wiConverter` in `public/js/webimage.js` |
| [FILES.md](FILES.md) | `UploadController` (one file per request, check order and error codes) and `FileController` (preview, output with Content-Disposition, ZIP, fake Tayon), ownership 404 / purged 410, `throttle:uploads`, storage layout under `storage/app/private/work/{uuid}` and when files are deleted |
| [PRESETS.md](PRESETS.md) | Built-in presets in `app/Support/Presets.php` with their exact settings, user presets (`presets` table, 30 max), `applyPreset` / `savePreset` / `deletePreset`, the Account page list |

## Quick Reference

- Component: `app/Livewire/Converter.php` + `resources/views/livewire/converter.blade.php`; JS: `wiConverter` / `wiEditor` in `public/js/webimage.js`.
- Converting from any page except `/b/{uuid}` redirects to `/b/{uuid}`.
- A batch is locked while `queued`/`processing` (the server refuses uploads with 409, Tayon adds and setting changes too); purged batches answer 410 for every file.
- Files: `storage/app/private/work/{batch uuid}/{src,preview,out/{image uuid}}`.
- Other people's batches and files are 404; admins (`is_admin`) can open any batch.
