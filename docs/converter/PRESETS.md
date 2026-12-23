# Presets

Built-in presets (`app/Support/Presets.php`), user presets (table `presets`, model `App\Models\Preset`), the converter actions that apply, save and delete them, and the preset list on the Account page.

---

## Built-in presets

`Presets::all()` returns `key => [label, hint, icon, settings, overlays?]`. Each `settings` starts from `SettingsSchema::defaults()` (quality 80, strip metadata on, no resize, no crop) and replaces only what is listed.

| Key | Label | Changes from the defaults | Overlays |
|-----|-------|---------------------------|----------|
| `web` | Web optimized (hint "Longest side up to 1920 px, quality 80") | resize `fit` 1920 × 1920 | none |
| `blog` | Blog image | crop aspect `blog` (1200×800), sizes 480, 768 | none |
| `hero` | Hero banner with text | crop aspect `hero` (1920×1080), sizes 768, 1280 | one `gradient`: `y` 0.35, `h` 0.65, opacity 75 |
| `darken` | Darken for text | none | one `full` overlay, opacity 40 |
| `og` | Social share (Open Graph) | crop aspect `og` (1200×630), `target_kb` 300 | none |
| `thumb` | Square thumbnail | crop `1:1`, resize `fill` 400 × 400, quality 75 | none |
| `product` | Product photo | resize `fit` 1000 × 1000, background colour `#ffffff`, quality 85 | none |
| `lossless` | Lossless (logos, screenshots) | `output.lossless = true` | none |

Labels and hints go through `__()`; icons are MDI classes (`mdi-web`, `mdi-post-outline`, `mdi-image-filter-hdr`, `mdi-brightness-4`, `mdi-share-variant`, `mdi-crop-square`, `mdi-shopping-outline`, `mdi-diamond-stone`).

Overlays sit outside `settings` in `all()`. `Presets::builtIn(string $key): ?array` returns one preset with `overlays` folded into `settings['overlays']`; always use `builtIn()` when you need the settings to apply.

Use-case pages start with a built-in preset through `Seo::USECASE_PRESETS` (`resize` → `web`, `overlay` → `darken`), applied in `Converter::mount()` only when there is no draft and no flashed `wi_settings`.

## User presets

Accounts can save their own presets. Table `presets`: `user_id` (cascade on user delete), `name`, `settings` (JSON, cast to array). Relation `User::presets()`. Schema: [../database/SCHEMA.md](../database/SCHEMA.md).

## Converter actions

All in `app/Livewire/Converter.php`.

| Method | Behaviour |
|--------|-----------|
| `applyPreset(string $key)` | Keys starting with `u:` load the signed-in user's preset by id (`u:{id}`); other keys use `Presets::builtIn()`. Unknown key: nothing happens. While the batch is busy, `settingsLocked()` refuses it (settings restored, notice "Settings cannot change while the images are being converted."). Replaces `$settings` with the normalized preset, saves it to the batch, toast "Preset applied". The whole settings array is replaced, including overlays and naming |
| `savePreset()` | Accounts only (guests: no-op). Validates `presetName` required, string, max 80. Maximum **30 presets** per user, unless the name already exists ("You can save up to 30 presets."). Stores the normalized settings with `crop.rect` set to null (a crop rectangle belongs to one image), `updateOrCreate` by trimmed name (same name overwrites), clears the field, toast "Preset saved" |
| `deletePreset(int $id)` | Deletes one of the signed-in user's presets (no toast) |

Per-image overrides are never part of a preset: only batch settings are saved.

### In the view

`resources/views/livewire/converter.blade.php`, settings card:

- **Presets** dropdown (disabled while the batch is busy): built-in presets with icon, label and hint, then a "My presets" section with each user preset (`applyPreset('u:{id}')`) and a delete button (`wire:confirm` "Delete this preset?").
- "Save these settings as a preset" form under the convert button, shown only to accounts (`@auth`), placeholder "e.g. Blog hero".

## Account page list

`app/Livewire/Account/Profile.php` card "My presets" (`resources/views/livewire/account/profile.blade.php`): each preset by name with a one-line summary (`SettingsSchema::summary(SettingsSchema::normalize($settings))` joined by ` · `) and a **Remove** button (`deletePreset($id)`, confirm "Delete this preset?", toast "Preset deleted"). Empty state "No presets yet." Presets are created only from the converter. See [../accounts/AUTH.md](../accounts/AUTH.md#account-page).

Tests: `test_presets` in `tests/Feature/ConverterFlowTest.php` (built-in `og` applies, `hero` saved as "My hero" keeps its overlay, `u:{id}` re-applies it).
