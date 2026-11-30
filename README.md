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
  appeals, word filters, file blocking and an action log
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
`public/uploads/`. To upgrade, replace `src/` and `public/` but keep
`data/` and `public/uploads/`.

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

Country flags, paid passes, advertising, importing from other engines,
translations, moving threads between boards, staff post search, third-party
CAPTCHA services.

## Licence

GNU General Public License v3. See `LICENSE`.

Channel is an independent project and is not affiliated with any other imageboard.
