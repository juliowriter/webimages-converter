# Promo Boxes

The two Tayon promo slots (`sidebar` and `home`): how they are defined, stored, cached, edited at `/admin/promos` and rendered, in HTML mode (per locale) or image mode (one image per screen size).

---

## Files

| File | Role |
|------|------|
| `app/Support/Promo.php` | Slot definitions (`SLOTS`), `LOCALES`, `link()`, `defaultHtml()` |
| `app/Models/PromoSlot.php` | Table `promo_slots`, cached lookup `forKey()`, localization, `sources()`, `isVisible()` |
| `app/Livewire/Admin/Promos.php` + `resources/views/livewire/admin/promos.blade.php` | Admin editor (route `admin.promos`, menu "Promo boxes") |
| `resources/views/partials/promo.blade.php` | Renders one slot |
| `routes/web.php` route `promo.image` | Serves uploaded promo images |
| `database/migrations/2026_11_20_000100_create_promo_slots_table.php` | Table, plus both slots seeded in `html` mode with the default HTML and `link_url = Promo::link($key, 'en')` |
| `tests/Feature/PromoTest.php` | Feature tests |

## Slots

| Key | Label | Where it renders | Breakpoints (key: media, recommended size) |
|-----|-------|------------------|---------------------------------------------|
| `sidebar` | Sidebar (above "A free tool by Tayon") | `layouts/partials/navbar.blade.php`, every page with the app layout | `desktop`: no media query, 360 × 240 (desktop sidebar ≥ 900px) |
| `home` | Home page (below the converter) | `livewire/converter.blade.php` under the files card, only when `$hero` (home page, not use-case or batch pages) | `lg`: `(min-width: 1200px)`, 720 × 360 · `md`: `(min-width: 576px)`, 1600 × 400 · `sm`: no media query, 1080 × 540 |

Breakpoints are listed most specific first. `Promo::LOCALES` = `en`, `pt_BR`, `es`.

## Table `promo_slots`

| Column | Content |
|--------|---------|
| `key` | `sidebar` or `home` (unique) |
| `mode` | `off`, `html` or `image` |
| `html` | JSON `locale => html` |
| `images` | JSON `breakpoint => {file, w, h}` |
| `link_url` | Click target in image mode (max 500) |
| `alt` | JSON `locale => alt text` |
| `updated_by` | Admin user id (null on user delete) |

## Model: `PromoSlot`

| Method | Behaviour |
|--------|-----------|
| `forKey(string $key): ?self` | `Cache::rememberForever("promo:$key")` of the row attributes (or `false` when missing), so page views make no query. The cache is cleared on `saved` and `deleted` |
| `localizedHtml()`, `localizedAlt()` | Value for `app()->getLocale()`, falling back to `en` when empty |
| `sources(): array` | Uploaded images in breakpoint order, each with its `media` query |
| `isVisible(): bool` | `html` mode: localized HTML not empty. `image` mode: at least one image. `off`: false |

Edit slots through the admin page or Eloquent; a raw SQL update leaves the cached copy stale until `php artisan cache:clear`.

## Rendering: `partials/promo.blade.php`

Include with `@include('partials.promo', ['promoKey' => 'home'])`; the admin preview passes an unsaved `$promo`. Nothing renders unless `isVisible()`.

- Wrapper: `<aside class="wi-promo wi-promo--{key}" aria-label="Tayon">`; the `home` slot in HTML mode also gets `wi-card wi-card--tight`.
- **HTML mode**: outputs `localizedHtml()` unescaped (`{!! !!}`). Only admins can write it.
- **Image mode**: a `<picture>`; when there is more than one image, each image with a media query becomes a `<source media srcset width height>`; the `<img>` (used when no `<source>` media matches, i.e. phones) uses the last uploaded image in breakpoint order (`end($sources)`, the narrowest, normally `sm`), with `width`, `height`, alt (`localizedAlt()` or "Tayon"), `loading="lazy"`, `decoding="async"`. Wrapped in `<a href="{link_url}" target="_blank" rel="noopener" class="wi-promo-img">` when a link is set, else a `div.wi-promo-img`.

Styles: `.wi-promo-*` classes in `public/css/webimage.css`.

## Default HTML

`Promo::defaultHtml(string $slot): array` returns HTML per locale (copy: "CRM and AI Automation for your small business", CTA "Discover Tayon" and translations). Links come from `Promo::link($slot, $locale)`: `Seo::tayonUrl('', $locale)` + `?utm_source=webimage&utm_medium={slot}&utm_campaign=promo`.

| Slot | Markup |
|------|--------|
| `sidebar` | `<a class="wi-promo-box">` with `wi-promo-kicker` (robot icon, "Tayon"), `wi-promo-title`, `wi-promo-text` (short text), `wi-promo-cta` |
| `home` | `wi-promo-kicker` ("From the makers of this tool"), `h5.wi-card-title`, `p.wi-muted`, `a.btn.btn-sm.btn-outline-primary` |

## Admin editor: `Admin\Promos`

One card per slot. State:

| Property | Shape |
|----------|-------|
| `form` | `key => [mode, html[locale], link_url, alt[locale]]` (loaded with every locale present) |
| `uploads` | `key => [breakpoint => TemporaryUploadedFile]` (`WithFileUploads`) |
| `tab` | `key => locale` of the open HTML tab (starts at `en`) |

| Method | Behaviour |
|--------|-----------|
| `mount()` | Loads each slot (`slot()` uses `firstOrCreate` with mode `off` when missing) |
| `restoreDefault($key)` | Puts `Promo::defaultHtml($key)` in the form and sets mode `html` (not saved until Save; confirm "Replace the HTML in all languages with the default text?") |
| `save($key)` | Validates mode `off,html,image`; each HTML ≤ 20000 chars; `link_url` http(s) URL ≤ 500; each alt ≤ 200; uploads `image`, `jpg,jpeg,png,webp,gif`, ≤ 1024 KB. Stores each upload as `storage/app/private/promos/{sha1 of the file}.{ext}` with its size from `getimagesize()`, deleting the replaced file if no slot uses it. Image mode with no image: error "Upload at least one image, or pick another mode." Saves trimmed values and `updated_by`, logs `promo.update`, clears uploads, flashes "Saved" |
| `removeImage($key, $bp)` | Removes that breakpoint's image (file deleted when unused); a slot in image mode with no images left switches to `off`. Logs `promo.remove_image` |
| `preview($key)` | Unsaved `PromoSlot` from the form for the live preview: HTML/alt of the open tab (falling back to `en`) and the saved images |

The view: mode switch (Off / HTML / Image); in HTML mode, a locale tab bar and one textarea per locale (empty non-English HTML = use the English one), a hint listing the usable classes, and "Restore default HTML"; in image mode, one row per breakpoint with the current or pending thumbnail, recommended size ("JPG, PNG, WebP or GIF, up to 1 MB"), file input and Remove, then the link field and one alt field per locale. Right column: live preview through the same partial. Footer: Save and "Last saved {when}".

## Image route

```php
Route::get('/promo/{file}', …)->where('file', '[a-f0-9]{40}\.(jpg|png|webp|gif)')->name('promo.image');
```

Serves `storage/app/private/promos/{file}` with `Cache-Control: public, max-age=31536000, immutable` (file names are content hashes, so a new image gets a new URL). The pattern blocks path traversal; a missing file is 404.

## Tests (`tests/Feature/PromoTest.php`)

| Test | Checks |
|------|--------|
| `test_default_promos_show_in_sidebar_and_home_in_every_locale` | Both slots render with the default copy in en, pt-BR, es and the locale's Tayon link |
| `test_off_mode_hides_the_box` | `off` hides `home`, sidebar stays |
| `test_image_mode_renders_picture_and_serves_the_file` | `<picture>`, `media="(min-width: 1200px)"`, alt text, the `<img>` sized like the `sm` image, `immutable` cache header, traversal 404 |
| `test_admin_page_is_admin_only_and_saves` | 404 for non-admins; saving English sidebar HTML keeps other locales; image mode without image errors on `uploads.home` |
| `test_admin_can_upload_an_image` | Upload stores the file with its size; removing it deletes the file and sets mode `off` |
