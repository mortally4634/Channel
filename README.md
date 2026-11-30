# Channel

A classic-style imageboard engine you can build your own board on. PHP, SQLite or
MySQL, no framework, no packages to install and no build step.

## Features

- Front page, board pages, catalog, threads and a read-only archive
- Images, optional WebM and MP4, thumbnails, spoilers, metadata removal
- Tripcodes (`name#pw`) and secure tripcodes (`name##pw`), sage, poster IDs
- Greentext, `>>123`, `>>>/board/123`, `[spoiler]`, `[code]`
- Quick reply, quote previews, backlinks, image expanding and hover, thread and
  post hiding, thread watcher, auto-update, keyboard shortcuts
- Peach, Blue, Grey and Dark themes, and a phone layout
- Janitor, Moderator and Admin roles, reports, bans and range bans, warnings,
  appeals, word filters, file blocking, post search, thread moving and an action
  log
- Country flags
- English, Spanish, French and German
- Built-in verification code, Cloudflare Turnstile, hCaptcha, reCAPTCHA, or your own
- Importers for vichan, Tinyboard and TinyIB
- Read-only JSON feed

Pages work without JavaScript.

## Try it locally

```sh
docker compose up --build -d
docker compose exec channel cat data/setup-key.txt   # after opening the site once
```

Open <http://localhost:8137>.

## Install on web hosting

Needs PHP 8.2 or newer with `pdo_sqlite` or `pdo_mysql`, `gd`, `mbstring` and
`fileinfo`. `exif` is recommended (photo rotation). Video also needs FFmpeg.

1. Upload the files.
2. Point the web root at `public/`. If your host cannot do that, upload the whole
   folder; the top-level `.htaccess` serves only `public/` (Apache with
   `mod_rewrite`). For nginx see `nginx.conf.example`.
3. Make `data/` and `public/uploads/` writable by the web server.
4. Open the site. Read the key from `data/setup-key.txt` and finish setup.

Then check that `https://your-site/data/config.php` does **not** show anything.

## Running a board

Log in at `/admin`. **Boards** adds boards and sets their limits. **Staff** adds
accounts. **Site text** edits the name, news, rules and FAQ. While logged in, each
post has a **Mod** link.

To run expiry on a quiet site, add a cron job: `php /path/to/cron.php`.

## Country flags

1. Put a MaxMind-format country database at `data/geoip.mmdb`. Free ones are
   MaxMind GeoLite2 Country (account needed) and DB-IP IP to Country Lite
   (attribution required). Check the licence of the one you pick, and update it
   regularly.
2. Under **Manage > Boards**, turn on **Show country flags** for each board.

With Docker: `docker compose cp country.mmdb channel:/var/www/channel/data/geoip.mmdb`

Behind Cloudflare or a similar proxy you can instead name its country header under
**Manage > Settings**. Do this only if every visitor comes through the proxy.
Flags are saved when a post is made. Private and local addresses have none.

## Verification services

Choose one under **Manage > Settings** and enter its keys. Turn verification on or
off per board under **Boards**. To add another service see `captcha/README.md`.

## Languages

Visitors pick a language in the footer; the default is set under **Manage >
Settings**. To add one, copy `lang/es.php` to `lang/<code>.php` and translate the
right-hand side. Keep `{placeholders}` as they are. The shipped translations have
not been reviewed by native speakers. Board names and the text you write are not
translated.

## Importing from another engine

Import one board at a time into a new or empty board. Back up first. Post numbers,
files, tripcodes, sticky and closed state are kept. Deletion passwords, bans,
staff accounts and all but the first file of a post are not.

```sh
# vichan or Tinyboard
IMPORT_DB_PASSWORD=secret php import.php vichan \
  --source="mysql:host=localhost;dbname=vichan;charset=utf8mb4" --user=vichan \
  --files=/var/www/vichan --board=b

# TinyIB using SQLite
php import.php tinyib --source=sqlite:/var/www/tinyib/tinyib.db \
  --files=/var/www/tinyib --board=b --table=b_posts
```

With Docker, copy the old files in with `docker compose cp`, then run the command
with `docker compose exec -u www-data channel php import.php ...`. TinyIB's flat
file mode is not supported.

## Versions

The version is `App::VERSION` in `src/App.php` and goes up by 0.0.1 with every
change. It is shown in the footer. Database changes are applied automatically.

## Security

- Use HTTPS.
- The built-in verification code only stops simple bots.
- Visitor addresses are taken from the connection. Behind a proxy or CDN,
  configure the web server to restore the real address (Apache `mod_remoteip`,
  nginx `real_ip`), or one ban will block everyone.
- Poster addresses are erased after 30 days (`ip_days` in `data/config.php`).
- Uploads must never execute scripts. Keep the provided server rules.
- Keep PHP, GD and FFmpeg up to date: they process files from strangers.
- This software has automated tests but no independent security review.

## Your responsibilities

If you host an imageboard you are responsible for what is on it. Have rules, have
enough moderators, know the law where you and your server are, and know how to
report illegal material to the authorities before you open to the public.

## Backups and upgrades

Back up `data/` (settings and the SQLite database; or dump MySQL) and
`public/uploads/`. To upgrade, replace `src/`, `public/` and `lang/` but keep
`data/`, `public/uploads/` and your files in `captcha/`. With Docker run
`docker compose up --build -d`.

## Banners

Put pictures (ideally 300x100) in `public/img/banners/`. Board pages show one at
random. Remove them all to show none.

## Theming

Each theme in `public/css/channel.css` is a block of colour variables. Copy one,
rename it, and add the name to `styleSelector()` in `src/View.php`.

## Layout

```
public/   web root: entry point, styles, scripts, artwork, uploads
src/      the engine
data/     configuration and database (private)
tests/    php tests/run.php   and   php tests/web.php
```

Tests in Docker: `docker compose exec channel php tests/run.php`

## Not included

Paid passes, advertising, drawing tools and maths notation.

## Licence

GNU General Public License v3. See `LICENSE`.

Flag artwork and country names are from [flag-icons](https://github.com/lipis/flag-icons)
(MIT, see `public/img/flags/LICENSE`).

Channel is an independent project and is not affiliated with any other imageboard.
