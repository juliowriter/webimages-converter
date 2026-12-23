<p align="center"><a href="https://webimage.tayon.app"><img src="public/images/logo.png" alt="Tayon" height="56"></a></p>

<h1 align="center">WebImage</h1>

<p align="center">
  Free, open-source image to WebP converter.<br>
  Batch upload, crop, resize, add overlays, hit a target file size and get the <code>srcset</code> HTML.
</p>

<p align="center">
  <a href="https://webimage.tayon.app"><b>Try it online</b></a> ·
  <a href="https://webimage.tayon.app/pt-br">Português</a> ·
  <a href="https://webimage.tayon.app/es">Español</a>
</p>

<p align="center">
  <img alt="PHP 8.2+" src="https://img.shields.io/badge/PHP-8.2%2B-777BB4">
  <img alt="Laravel 12" src="https://img.shields.io/badge/Laravel-12-FF2D20">
  <img alt="Livewire 3" src="https://img.shields.io/badge/Livewire-3-FB70A9">
  <a href="LICENSE"><img alt="AGPL-3.0" src="https://img.shields.io/badge/license-AGPL--3.0-blue"></a>
</p>

![The WebImage converter with three images and the settings panel](.github/screenshots/converter.webp)

## Features

**Convert**
- JPG, PNG and WebP in, WebP out, one image or a whole batch
- Quality slider, lossless mode, or a maximum file size in KB
- Extra widths for responsive images, with ready-to-paste `<picture>` / `srcset` HTML
- EXIF and GPS metadata removed by default, SEO-friendly file names, ZIP download

**Edit**
- Resize by width, height or percentage, or fit, fill and exact dimensions
- Crop by preset (square, 16:9, story, Open Graph, blog, hero…) or draw the area
- Rotate, flip, brightness, contrast, saturation, grayscale and blur
- Overlays that keep text readable: solid, gradient, vignette and shapes, with opacity and soft edges
- Live preview in the browser, and settings per image or for the whole batch

**Run it as a service**
- Works without an account; optional accounts add history and saved presets
- Separate limits for guests and accounts, and automatic deletion of expired files
- Admin area: statistics, users, batches, queue and promo boxes
- English, Brazilian Portuguese and Spanish, dark and light themes
- Optional bot protection with Cloudflare Turnstile

![The image editor](.github/screenshots/editor.webp)

## How it works

```
upload ──▶ header check only ──▶ queue: preview ──▶ editor (live preview in the browser)
                                                         │
download / ZIP / srcset HTML ◀── queue: Imagick ◀── convert
```

Images are never decoded inside a web request. A queue worker does all the Imagick work, so web
processes stay small and a large batch does not block the site.

## Requirements

- PHP 8.2 or newer with `imagick` (built with WebP support), `zip`, `mbstring`, `dom` and a PDO driver
- [Composer](https://getcomposer.org)
- SQLite (default), MySQL or MariaDB

There is no JavaScript build step, so Node is not needed.

Check WebP support with `php -r "print_r(Imagick::queryFormats('WEBP'));"`. An empty list means your
ImageMagick was built without it.

## Quick start

```bash
git clone https://github.com/juliowriter/webimages-converter.git
cd webimages-converter
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
```

Then run these two commands in separate terminals:

```bash
php artisan serve
php artisan queue:work --queue=previews,images,default --timeout=130 --memory=512
```

Open http://localhost:8000. Without the queue worker, uploads work but previews and conversions
never finish.

PHP often limits uploads to 2 MB. To accept larger images, set this in your `php.ini`:

```ini
upload_max_filesize = 25M
post_max_size = 30M
```

To create an administrator (the command prints a generated password for a new user):

```bash
php artisan webimage:make-admin you@example.com
```

## Configuration

Everything is set in `.env`; the integrations are all optional.

| Variable | Default | Purpose |
|---|---|---|
| `DB_CONNECTION` | `sqlite` | `mysql` or `mariadb` with the usual `DB_*` values |
| `WI_GUEST_MAX_FILES`, `WI_GUEST_MAX_MB` | `10`, `15` | Files per batch and MB per file for guests |
| `WI_GUEST_PER_HOUR`, `WI_GUEST_RETENTION` | `20`, `60` | Images per hour, and minutes files are kept |
| `WI_USER_MAX_FILES`, `WI_USER_MAX_MB` | `50`, `25` | The same limits for accounts |
| `WI_USER_PER_HOUR`, `WI_USER_RETENTION` | `50`, `1440` | |
| `APP_INDEXABLE` | on in production | Lets search engines index the public pages |
| `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY` | empty (off) | [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/) human check |
| `REXSET_EMAIL_API_KEY` | empty | Sends password-reset emails. Without it no email is sent |
| `TAYON_MEDIA_FAKE` | `true` in `.env.example` | Uses a demo media library instead of a real Tayon account |
| `TAYON_EMAIL_API_KEY` | empty | Remote email validation. Without it the same checks run locally |

### Tayon media library

Users can pick images from a [Tayon](https://tayon.ai) media library and save the results back to it.
With `TAYON_MEDIA_FAKE=true` you can try this without an account: any key opens a demo library. Set it
to `false` to connect to the real service.

## Running in production

- Set `APP_ENV=production`, `APP_DEBUG=false` and your `APP_URL`, and serve only the `public/` folder.
- Keep the queue worker running with Supervisor or systemd, using the command above. Restart it after
  each deploy with `php artisan queue:restart`.
- Add the scheduler to cron. It deletes expired files:

  ```cron
  * * * * * cd /path/to/webimage && php artisan schedule:run >> /dev/null 2>&1
  ```

- Allow request bodies of about 30 MB in your web server (`client_max_body_size 30m;` in nginx).
- Change the name, logo, footer links and `Sitemap` line in `public/robots.txt` to your own.

## Tests

```bash
php artisan test
```

The tests use an in-memory SQLite database and need no external services.

## Documentation

How the app works inside, from the image pipeline to the database tables, is in [docs/](docs/README.md).

## Contributing

Issues and pull requests are welcome. For a larger change, please open an issue first. This repository
is published from an internal one, so accepted pull requests are applied there and appear here with
the next update.

- Add a test next to the closest existing one.
- Wrap text shown to users in `__()` and translate it in `lang/pt_BR.json` and `lang/es.json`.
- `public/js/webimage.js` mirrors `app/Services/ImageProcessor.php` for the live preview. Change both together.

## Security

Please do not report vulnerabilities in a public issue. Use
[private vulnerability reporting](https://github.com/juliowriter/webimages-converter/security/advisories/new) instead.

## License

WebImage is released under the [GNU Affero General Public License v3.0 or later](LICENSE). If you run a
modified version as a network service, you must offer its source code to the users of that service.

The Tayon name and logo are not covered by this licence. Please replace them in your own deployment.
Bundled third-party files keep their own licences, listed in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
