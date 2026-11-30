# Channel: design

Date: 2026-11-29
Status: waiting for approval. Replaces the earlier front-end-only version.

## Intent

Channel is a complete imageboard engine, released as a template that other people
install and build their own imageboards on. It should look and behave as close to
4chan as independently written software can, and be easy both to run and to use.

## Goals

- A full backend: boards, threads, posting, uploads, archive and moderation.
- Installs on ordinary PHP web hosting: upload, open a setup page, done.
- Owners manage boards, staff, rules and settings in the browser.
- Safe to put on the public internet with its default settings.

## Non-goals (first release)

- Paid passes, advertising, country flags, drawing tools, maths notation, Flash.
- Importing data from vichan or other engines.
- Federation and translations.
- Large-site scaling (multiple servers, caching layers).

## Anti-goals

- Using 4chan's source code, whether leaked or reposted, or its logo, mascot,
  banners, rules text, posts or images.
- Presenting Channel as 4chan or as connected to it.
- Features that look protective but are not.

## Constraints

- All code and artwork is original. Behaviour is modelled on public documentation,
  general knowledge of the site, and any pages the project owner saves from a
  browser as a visual reference. The live site has not been inspected, so details
  may differ from it.
- PHP 8.2 or newer with PDO (SQLite or MySQL driver), GD, mbstring and fileinfo.
  FFmpeg is optional and only needed for video.
- No framework and no third-party packages needed to run. No build step.
- Works on Apache and nginx.

## Approaches

| Approach | Gives | Costs |
|---|---|---|
| **1. New engine in PHP (chosen)** | Runs on cheap hosting | All written and security-tested from scratch |
| 2. New engine in Node.js | Cleaner development | Many cheap hosts cannot run it |
| 3. Fork vichan | Many features soonest | Old code, its upkeep and its licence |

The project owner asked for something like vichan, reverse engineered from 4chan,
and did not name a row. Choosing 1 is the builder's recommendation, subject to
approval of this document. Rebuilding behaviour from the outside rules out 3.

## Pages

| Address | Shows |
|---|---|
| `/` | Logo, welcome, news, boards by category, popular threads, statistics |
| `/{board}/`, `/{board}/2` | Thread previews, new-thread form, page links |
| `/{board}/catalog` | Thread grid with sorting, search and size options |
| `/{board}/thread/{n}` | Full thread, reply form, auto-update, counts |
| `/{board}/archive` | Closed, read-only threads that fell off the last page |
| `/rules`, `/faq` | Owner-editable text |
| `/banned` | Ban or warning, reason, expiry and appeal form |
| `/admin` | Staff area |
| `/install` | Setup, disabled once finished |

Pages are built on the server and work without JavaScript. Where the host cannot
rewrite addresses, an `index.php?/...` form works instead.

## Visitor features

**Posting**
- Name, options, subject, comment, file, spoiler, deletion password, CAPTCHA.
- Floating quick reply, quote on clicking a post number, drag, drop and paste,
  character counter, saved drafts, clear errors.
- A new thread needs a file. A reply needs a comment or a file.
- `sage` replies without bumping.
- `name#password` gives a classic tripcode; `name##password` gives a secure one
  using a secret held on the server. Staff can post with a role badge.
- Optional per-thread poster IDs.
- Delete your own post or file. Report a post with a reason.

**Text:** greentext, `>>123`, `>>>/board/`, `>>>/board/123`, `[spoiler]`,
`[code]`, links, backlinks, previews, "(You)", "(OP)", dead links.

**Reading:** expand images and video, hover zoom, hide threads and posts, thread
watcher with unread counts, relative times, keyboard shortcuts.

**Friendliness:** Peach (boards marked not safe for work, and the front page),
Blue (other boards) and Dark themes; a settings panel in plain language; a phone
layout; keyboard access; labelled fields; helpful empty and error states.

## Board rules

Each board has its own settings. Starting values:

| Setting | Default |
|---|---|
| Threads per page / pages | 15 / 10 |
| Bump limit / image limit | 300 / 150 |
| Comment length | 2000 characters |
| Wait between new threads / replies | 600 s / 60 s |
| File size | 4 MB, lowered to the host's upload limit if smaller |
| Archive kept for | 3 days |

Also per board: title, category, description, not-safe-for-work flag, default
name, forced anonymity, poster IDs, spoilers, video, CAPTCHA.

Past the bump limit replies no longer bump; past the image limit files are refused.
Threads pushed off the last page are archived, then deleted with their files.
Sticky threads are exempt. The same file cannot be posted twice in one thread.

## Files

JPEG, PNG and GIF, plus WebP; WebM and MP4 when FFmpeg is available. Thumbnails
are generated. Location and camera metadata is removed from still images.
Animation is preserved.

## Moderation

| Role | Can |
|---|---|
| Janitor | Delete posts and files on assigned boards, handle reports, request bans |
| Moderator | Also ban and warn, sticky, close, move threads, handle appeals, see addresses |
| Admin | Also manage boards, staff, text, filters and settings |

- Report queue, post search, delete all posts by one poster.
- Bans by address or range, one board or all, timed or permanent, with warnings
  and appeals.
- Word filters (replace, reject or ban), banned file hashes, and a one-step
  "remove and block this file".
- A log of every staff action.
- Poster addresses are visible only to Moderators and Admins and are erased from
  posts after a set period (default 30 days). Bans keep what they need.

## Security

- Prepared database statements and escaped output everywhere.
- Post text is turned into HTML by the server from an allowed set of markup only.
- Forms that change data are protected against cross-site request forgery.
- Staff passwords use PHP's password hashing; login attempts are limited.
- Uploads are checked by content, limited in dimensions, renamed by the server,
  and stored where scripts cannot run. SVG is refused.
- Settings, database and secrets are kept outside the public folder, with deny
  rules for hosts where that is impossible.
- A built-in image CAPTCHA, honestly described as weak against determined bots,
  with an option to plug in hCaptcha or Turnstile.

## How it fits together

```
public/        entry point, stylesheets, scripts, uploads   <- web root
src/
  http/        routing, requests, sessions
  board/       threads, posts, pruning, archive
  post/        validation, text formatting, tripcodes
  media/       upload checks, thumbnails
  mod/         staff, reports, bans, filters, log
  captcha/
  db/          queries and schema upgrades
templates/     pages
data/          configuration and SQLite database   (private)
```

Scheduled jobs (pruning, expiry, erasing addresses) run during normal requests,
with an optional cron command.

A read-only JSON feed (`boards.json`, `{board}/catalog.json`,
`{board}/thread/{n}.json`) drives auto-update and previews. It uses the same field
names as 4chan's published API (`no`, `resto`, `time`, `name`, `trip`, `sub`,
`com`, `tim`, `filename`, `ext`, `fsize`, `w`, `h`, `replies`, `images`, `sticky`,
`closed`) so existing tools are easier to adapt. Private data never appears in it.

## Setup and sharing

- Setup page: checks the server, creates the database and the first Admin, writes
  the configuration and locks itself.
- `README.md`: installing on shared hosting, Apache, nginx and Docker; backups;
  upgrades; theming; and the owner's responsibilities for moderation and illegal
  content.
- A Docker setup for trying it locally.
- MIT licence, original logo and sample content.

## Build order

Each stage ends with something that runs.

1. Install, boards, posting, images, reading pages.
2. Staff area, reports, bans, filters, CAPTCHA, cooldowns.
3. Browser features, catalog, archive, JSON feed, themes, video.
4. Documentation, hardening pass, release packaging.

Nothing is fit for public use before stage 4 is finished.

## Checking it

- Automated tests for formatting (including hostile input), posting rules,
  tripcodes, upload checks, pruning and each role's permissions, on SQLite and
  MySQL. PHPUnit is used for development only. PHP is not installed on this
  machine, so tests run in Docker.
- A browser pass over every page at desktop and phone widths in all themes.
- A security review before release.

## Done when

1. A fresh upload is installed through the setup page and an Admin creates a board
   without editing files.
2. Visitors can post, reply, upload, delete and report, with and without
   JavaScript.
3. Staff can act on a report and ban a poster, and the log shows it.
4. Hostile text and disguised files are rendered harmless or refused.
5. The tests pass on both databases.

## Left to the builder

Database schema, class design, exact colours and spacing, sample content and
shortcut keys.
