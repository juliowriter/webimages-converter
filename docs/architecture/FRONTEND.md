# Front End

How the UI is put together without a build step: the two layouts and their partials, the Tayon theme assets, `public/css/webimage.css` and its tokens, dark/light theming, the mobile header and drawer, the modules of `public/js/webimage.js`, the global helpers in `scripts.blade.php`, and the icon rule. Read it before touching any Blade layout, CSS or JS.

---

## No build step

CSS and JS are plain files under `public/`, edited in place. Livewire 3 serves its own script (with Alpine 3) at `/livewire/livewire.js` through `@livewireScripts`. There is no Vite, npm or Tailwind.

After changing `public/css/webimage.css` or `public/js/webimage.js`, bump `app.asset_version` in `config/app.php`: Cloudflare caches the `?v=` URLs ([CONFIG.md](CONFIG.md#bumping-asset_version)).

## Layouts

| Layout | Used by | Structure |
|--------|---------|-----------|
| `resources/views/layouts/app.blade.php` | public pages, `/b/{uuid}`, `/history`, `/account`, `/admin/*` | `body.wl-dark.wi-app` → `.page-wrapper` → navbar (sidebar) + `.inner-page-wrapper` (topbar, `.container-fluid.main-container.wi-root` with content, footer). Shows the "language offer" banner on marketing pages when the browser language differs from the page (dismissal kept in `localStorage.wiLangOffer`), and `session('error')`. Footer: links to every `Seo::PAGES` page, the three locales (on a public page: that page's URL in each language; on app pages: `route('locale', code)`, staying on the page), Tayon terms and privacy. An inline jQuery script handles the sidebar collapse. |
| `resources/views/layouts/auth.blade.php` | `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` | `body.account-body.accountbg.wl-dark.wi-auth`: a top strip (back to the converter, EN/PT/ES, theme toggle), a centred `.auth-card` with the logo, the form, then terms and privacy links. |

Both render `{{ $slot }}` (full-page Livewire components) and `@yield('content')` (Blade pages that `@extends`).

### Partials (`resources/views/layouts/partials/`)

| Partial | Contents |
|---------|----------|
| `head.blade.php` | charset, viewport, `csrf-token` meta; title, description, robots, canonical, hreflang alternates, Open Graph and Twitter tags, JSON-LD (marketing pages only, from `Seo`); favicons and manifest; stylesheets in this order: `assets/css/bootstrap.min.css?v=`, `assets/css/materialdesignicons.min.css?v=`, `plugins/sweet-alert2/sweetalert2.min.css`, `css/theme.css?v=`, `css/app-new-layout.css?v=`, an inline `:root` block with the Tayon `--app-*` dark tokens, `css/app-dark-theme.css?v=`, `css/webimage.css?v=` (`?v={config('app.asset_version')}`, no fallback in the view); `@livewireStyles`, `@stack('head')`. |
| `theme-script.blade.php` | Runs first in `<body>`: removes `wl-dark` when `localStorage.appTheme === 'light'`. Defines `wlToggleTheme()` and `wlThemeIcon()`. |
| `navbar.blade.php` | The sidebar (`.app-navbar-container.wi-navbar`): brand, menu items (Convert images, My images, How it works, Account when signed in), an Admin section for admins (Dashboard, Users, All batches, Queue, Promo boxes), the phone-only block `.wi-nav-mobile` (sign-up / sign-in buttons for guests, EN/PT/ES, theme toggle), and the footer with the `sidebar` promo slot. |
| `topbar.blade.php` | Menu button `#toggleNavbar`, mobile brand, "Administrator" badge, language dropdown and theme toggle (`.wi-topbar-wide`), user menu (Account, My images, Sign out) or Sign in + Create free account; phones get one `.wi-topbar-narrow` Sign in button. |
| `scripts.blade.php` | jQuery, Bootstrap bundle, SweetAlert2, `@livewireScripts`, the global helpers below, a `session('toast')` toast, `@stack('scripts')`. |

Language links point to the same marketing page in the other locale (`Seo::url(Seo::page(), $code)`), or to `/locale/{code}` on non-marketing pages.

### Other shared views

| View | Purpose |
|------|---------|
| `resources/views/components/bot-protection.blade.php` | `<x-bot-protection action="…" />`: the hidden honeypot input `website` (`.wi-hp`) and, while `HumanCheck::required()`, a `wire:ignore` Turnstile box driven by `wiTurnstile`. Used in the login, register and forgot-password forms. See [../security/BOT-PROTECTION.md](../security/BOT-PROTECTION.md). |
| `resources/views/partials/editor.blade.php` | The image editor modal (`x-data="wiEditor($wire)"`, opened by the window event `wi-edit`, `wire:ignore` so Livewire never morphs the Cropper DOM). |
| `resources/views/partials/picture-snippet.blade.php` | The `<picture>`/`srcset` HTML shown with results ("Copy HTML"). |
| `resources/views/partials/promo.blade.php` | One promo slot (`sidebar` or `home`), see [../admin/PROMOS.md](../admin/PROMOS.md). |

## Theme assets (Tayon, Bootstrap 4)

| File | Role |
|------|------|
| `public/assets/css/bootstrap.min.css`, `public/assets/js/bootstrap.bundle.min.js` | Bootstrap 4 (dropdowns, modals, grid, utilities like `d-md-block`, `ml-2`). |
| `public/css/theme.css` | Our base theme on top of stock Bootstrap: type scale, buttons, forms, tables, cards, sign-in frame; `@import`s Google Fonts Poppins and Roboto. |
| `public/css/app-new-layout.css` | Tayon layout: `.app-navbar-container`, `.app-topbar-container`, `collapsed-menu` / `active-menu`. |
| `public/css/app-dark-theme.css` | Tayon dark theme, keyed on `body.wl-dark` and the `--app-*` tokens. |
| `public/assets/css/materialdesignicons.min.css` + `public/assets/fonts/` | Material Design Icons 4.9.95 (`mdi`), the official package. |
| `public/assets/js/jquery.min.js` | jQuery (theme, sidebar script). |
| `public/plugins/sweet-alert2/` | SweetAlert2: toasts (`wiToast`) and confirms. |
| `public/plugins/cropperjs/` | Cropper.js 1.6.2, loaded only by the converter. |
| `public/plugins/apexcharts/` | ApexCharts, loaded only by `livewire/admin/dashboard.blade.php` (`@push('scripts')`); the charts re-render on the `theme-changed` event. |

## `public/css/webimage.css`

App styles on top of the theme, sections in file order:

| Section | Covers |
|---------|--------|
| Tokens | light values on `body`, `body.wl-dark` mapping to `--app-*`, Poppins font |
| Primary colour | Bootstrap primary overridden to Tayon indigo |
| Sidebar, Topbar, Page frame | `.wi-navbar`, `.wi-brand`, `.wi-topbar-link`, `.wi-root`, `.wi-footer` |
| Forms, Source tabs, option cards, dropzone | `.wi-seg`, `.wi-drop` |
| Tables, Stats, Hero | admin tables, stat tiles, home hero |
| Auth | `.wi-auth*`, responsive below 992px |
| Public pages | `.wi-mk-*` (marketing content, grids, crumbs) |
| Tayon promo slots | `.wi-promo--sidebar`, `.wi-promo--home` |
| Converter | `[x-cloak]`, file grid, uploads, progress, results |
| Editor | `.wi-editor*`; Cropper needs an explicit box; stacked layout ≤900px |
| Modal (Tayon) | Tayon panel; ≤700px |
| Bot protection | `.wi-hp` (honeypot off-screen), `.wi-turnstile*` |
| Mobile top bar | ≤767px (see below) |
| Phone side menu | ≤899px drawer |
| Auth field icons, light auth contrast, errors | readability fixes for the theme |

### Tokens

Write new CSS with the `--wi-*` tokens only. They hold light values on `body` and map to the Tayon `--app-*` tokens under `body.wl-dark`:

| Token | Light (`body`) | Dark (`body.wl-dark`) |
|-------|-----------------|------------------------|
| `--wi-bg` | `#f1f5fa` | `var(--app-bg)` = `#0f1220` |
| `--wi-surface` | `#ffffff` | `var(--app-surface)` = `#171a2b` |
| `--wi-surface-2` | `#f7f8fc` | `#1d2135` |
| `--wi-border` | `#e3e7f1` | `var(--app-border)` = `#272b40` |
| `--wi-text` | `#303e67` | `var(--app-text)` = `#e8eaf2` |
| `--wi-muted` | `#6b6d75` | `var(--app-muted)` = `#9aa0b8` |
| `--wi-accent` | `#6366f1` | `var(--app-accent)` = `#6366f1` |
| `--wi-accent-hover` | `#4f46e5` | `var(--app-accent-hover)` = `#818cf8` |
| `--wi-accent-soft` | `rgba(99,102,241,.10)` | `rgba(99,102,241,.16)` |
| `--wi-sidebar` | `#0e021c` | `var(--app-bg)` |
| `--wi-success`, `--wi-danger`, `--wi-warning` | `#10b981`, `#dc2626`, `#f59e0b` | same |
| `--wi-radius` | `14px` | same |

The `--app-*` values are set on `:root` inline in `head.blade.php`.

### Dark and light theme

- Dark is the default: both layouts render `<body class="wl-dark …">`.
- `wlToggleTheme()` toggles `wl-dark` on `<body>`, stores `localStorage.appTheme` (`'dark'` or `'light'`), swaps every `.js-theme-icon` (sun in dark, moon in light) and dispatches `window` event `theme-changed` with `{ dark }`.
- `theme-script.blade.php` applies a stored `light` before the page paints.
- Turnstile widgets pick `theme: 'dark'` or `'light'` from the body class when they render.

### Mobile header and drawer

| Width | Behaviour |
|-------|-----------|
| ≤767px | Top bar shows only the menu button, the brand and one outlined **Sign in** button (`.wi-topbar-narrow`); `.wi-topbar-wide` items (language, theme, Sign in, Create free account) are hidden; the user's name is hidden. The drawer shows `.wi-nav-mobile`: Create free account, Sign in, EN/PT/ES, theme toggle. |
| ≤899px | The open sidebar (`.wi-navbar.active-menu`) becomes a fixed 272px drawer (max 85vw) with a dimmed backdrop (box-shadow) and left-aligned labels. |
| <900px (JS) | On load the sidebar starts collapsed. Tapping outside the open drawer (not on `#toggleNavbar`) collapses it. |
| ≥900px (JS) | The collapsed state is remembered in `localStorage.wiNavCollapsed`. |

## `public/js/webimage.js`

One IIFE, loaded only by the converter through Livewire's `@assets` block (`livewire/converter.blade.php`), right after Cropper.js. It exposes globals used from Alpine `x-data`:

| Global | Used in | Responsibility |
|--------|---------|----------------|
| `wiConverter(opts)` | `x-data` on `.wi-conv` in `livewire/converter.blade.php` | **Uploader:** drag and drop / file input, client-side checks (type, `maxBytes`, room left in the batch), `$wire.ensureBatch()` to get the batch uuid, then a queue sending 2 files at a time with `XMLHttpRequest` to `POST /b/{uuid}/upload` (CSRF header, progress bars), `$wire.$refresh()` when the queue drains. **`humanGate()`:** for guests when `needsHuman` and a site key exist, opens a modal, loads Turnstile with action `upload`, posts the token to `/human-check`; a 403 stops without retrying; closing the modal (`cancelHuman()`) rejects the gate's promise (`humanReject`) and every caller catches it. It also runs when `convert()` dispatches `wi-human-needed`, then calls `$wire.convert()` again. **`copy(text)`:** copies the picture snippet (Clipboard API, `execCommand` fallback). |
| `wiEditor($wire)` | `partials/editor.blade.php` | The per-image editor: opens on `wi-edit`, builds Cropper.js on the preview, aspect presets, rotate/flip (via `transformImage`), adjustments as CSS filters, overlay list with drag/resize on an SVG layer; `save()` calls `$wire.saveEdit(uuid, scope, result())` with crop fractions, adjust and overlays. |
| `wiOverlaySvg(overlays, W, H, selected)` | `wiEditor.renderOverlay()` | Builds the SVG markup that previews overlays (shapes, gradients, vignette, invert, feather blur) over the crop frame. |
| `transformImage(src, rotate, flipH, flipV)` (private) | `wiEditor` | Draws the preview rotated and flipped on a canvas and returns a WebP object URL, so Cropper works on the same orientation as the server. |

The editor preview must match `App\Services\ImageProcessor`; the mirrored formulas are in [../image-processing/EDITOR-PREVIEW.md](../image-processing/EDITOR-PREVIEW.md).

## Global helpers (`scripts.blade.php`)

| Helper | What it does |
|--------|--------------|
| `wiLoadTurnstile()` | Returns one shared Promise that injects `https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__wiTsReady` on first use. The script is never part of page HTML (`BotProtectionTest::test_public_pages_never_load_turnstile`). |
| `wiTurnstile(siteKey, action, onToken)` | Alpine object for `<x-bot-protection>`: renders the widget, passes the token to `$wire.set('turnstileToken', …)`, holds a form submit (capture-phase listener) until the token arrives and then re-submits with `requestSubmit()`, shows a wait or error note, `reset()` on the `turnstile-reset` window event. |
| `wiToast(icon, text)` | SweetAlert2 toast top-right, 3 s. Livewire's `toast` event (`$this->dispatch('toast', type:, text:)`) calls it. |
| `Livewire.hook('commit')` | After an action call (not a property update), finds the first validation error on the page and scrolls it into view; an error message not visible anywhere is shown as a 7 s error toast. |
| `Livewire.hook('request')` | A failed request with no response body shows a "Connection problem" toast. |

Strings inside these scripts go through `@js(__('…'))`, so they are translated like the rest of the UI.

## Icons

Only Material Design Icons that exist in the shipped `public/assets/css/materialdesignicons.min.css` render; many newer names (especially `*-outline` variants) are missing and show as blank. Check every new name:

```bash
grep -q '\.mdi-image-edit-outline:before' public/assets/css/materialdesignicons.min.css && echo ok || echo missing
```

Every `mdi-*` name currently used in `resources/views`, `app` and `public/js/webimage.js` is present.

