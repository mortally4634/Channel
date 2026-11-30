# Channel: design

Date: 2026-11-29
Status: waiting for approval

## Intent

Channel is a front-end imageboard template that will be released for other people
to use. It should feel as close to 4chan as an independently written template can,
and be easy to use both for visitors and for the person setting it up.

## Goals

- The classic imageboard layout and behaviour: front page, board pages, catalog,
  thread pages and posting.
- Works by double-clicking `index.html`. No install, build step, server or network.
- A visitor can try everything, including posting, with demo data.
- A template user can rename the site and change boards by editing one file.
- A backend developer can connect a real server by replacing one file.

## Non-goals

- Server code: storage, uploads, accounts, moderation tools, bans, rate limits.
- CAPTCHA (the post form leaves a marked place for one).
- Video uploads (WebM, MP4).
- Translations.

## Anti-goals

- Copying 4chan's code, logo, mascot, banners, rules text, posts or images.
- Presenting Channel as 4chan or as connected to it.
- A demo that looks secure but isn't. Anything that needs a server to be safe is
  labelled as demo-only.

## Constraints

- All code and artwork is original. Pages saved from a browser may be used only as
  a visual reference for layout.
- Plain HTML, CSS and JavaScript with no dependencies. Scripts are classic
  scripts, because ES modules and `fetch` of local files fail over `file://`.
- Current Chrome, Edge, Firefox and Safari.
- Post text is untrusted. It is rendered by building DOM nodes and text content,
  never by inserting it as HTML. Links are limited to `http` and `https`. This
  matters because users will connect the template to real servers.

## Approaches

| Approach | Gives | Costs |
|---|---|---|
| A. Working imageboard (Node.js, SQLite) | Runs as a real board | Most work; security upkeep |
| **B. Front-end only (picked)** | Pages and browser behaviour, easy to open and edit | Each user supplies the server |
| C. Theme for an existing engine | Posting and moderation for free | Tied to that engine and its licence |

B was chosen by the project owner, with user friendliness as a priority. A was the
recommendation, for running out of the box.

## Pages

| File | Shows |
|---|---|
| `index.html` | Logo, short welcome, boards grouped by category, popular threads, site stats, footer |
| `board.html?b=ID&p=N` | Board bar, title, new-thread form, thread previews (opening post and latest replies, omitted counts, expand in place), page links |
| `catalog.html?b=ID` | Grid of threads; sort by bump order, last reply, newest, reply count; search; small or large thumbnails; show or hide text |
| `thread.html?b=ID&t=N` | All posts, reply form, update button and auto-update, reply, image and poster counts, top and bottom navigation |
| `rules.html`, `faq.html` | Placeholder text for the template user to replace |
| `404.html` | Friendly "not found" with a way back |

An unknown board, thread or page number shows the same "not found" message.

## Visitor features

**Posting**
- Name, options, subject, comment, file, spoiler flag, deletion password.
- Floating, draggable quick reply, opened by clicking a post number.
- Clicking a post number inserts `>>N`.
- Drag and drop or paste a file; preview before posting.
- Character counter; the draft survives a reload; clear error messages.
- A new thread needs a file. A reply needs a comment or a file.
- `sage` in options replies without bumping.
- `name#password` shows a tripcode. The demo version is **not secure**; real
  tripcodes must be made by the server. The password is never stored or displayed.
- Delete your own post or just its file; report a post.

**Text**
- Greentext, `>>123`, `>>>/board/`, `>>>/board/123`, `[spoiler]`, `[code]`, links.
- Backlinks, hover previews, "(You)" and "(OP)" markers, struck-through dead links.

**Reading**
- Click to expand images, optional hover zoom, expand all.
- Hide threads and posts, and undo it.
- Thread watcher with unread counts.
- Relative time shown on hover.

**Friendliness**
- Themes: Peach (default for boards marked not safe for work), Blue (default for
  the rest), and Dark. The front page uses Peach. A visitor's choice overrides
  the default.
- Settings panel with a plain description of each option.
- Phone layout with no sideways scrolling and finger-sized controls.
- Usable by keyboard, labelled form fields, readable contrast.
- Helpful empty, loading and error states. A short list of keyboard shortcuts,
  which never fire while typing.

## How it fits together

```
index/board/catalog/thread .html
        |
   js/config.js      site name, categories, boards, limits   <- template user edits
   js/api.js         the only code that reads or writes posts <- developer replaces
   js/demo-data.js   sample threads
        |
   js/format.js      post text -> safe DOM
   js/render.js      posts, threads, catalog cards
   js/features/*     quick reply, previews, hiding, watcher, settings
   css/base.css, css/themes.css
```

Board lists, navigation and footers are drawn from `config.js`, so nothing is
repeated by hand across pages.

### Data shapes

- **Board:** `id, title, category, description, nsfw, defaultName, perPage,
  maxPages, bumpLimit, imageLimit, maxFileBytes, maxCommentLength`
- **Post:** `id, name, trip, subject, comment` (raw text), `time` (ms), `file`
  (`null` or `name, url, thumbUrl, width, height, bytes, spoiler`)
- **Thread:** `board, id, sticky, locked, lastBump, replyCount, imageCount,
  posterCount, posts` (opening post first)
- **Draft:** `name, options, subject, comment, file, spoiler, password`

Post numbers count up per board.

### The server connection (`js/api.js`)

Every function returns a Promise. A failure rejects with an Error whose message is
safe to show the visitor.

- `getHome()` returns `{popular, stats}`: `popular` is a list of threads carrying
  only the opening post; `stats` is `{boards, threads, posts}`
- `getIndex(board, page)` returns `{threads, page, totalPages}`; each thread
  carries its opening post and latest replies
- `getCatalog(board)` returns threads carrying only the opening post
- `getThread(board, thread)` returns a Thread or `null`
- `getPost(board, post)` returns `{threadId, post}` or `null`
- `createThread(board, draft)` returns `{threadId, postId}`
- `createReply(board, thread, draft)` returns `{postId}`
- `deletePost(board, post, password, fileOnly)` returns nothing
- `reportPost(board, post, reason)` returns nothing

### Demo behaviour

- New posts are saved in the browser (`localStorage`) and are visible only there.
  A visible "demo mode" notice says so, with a reset button.
- Uploads: JPEG, PNG, GIF and WebP. Images are shrunk before saving, so animated
  GIFs become still. When storage is full, the visitor is told and loses no draft.
- The demo enforces file type and size, comment length, bump limit (later replies
  do not bump), image limit (later files are refused), locked threads and removal
  of threads past the last page (sticky threads are kept).
- The demo keeps only a hash of each deletion password. Saved drafts and
  remembered names drop everything from `#` onward in the name field.
- Reports are accepted and discarded, and the message says so.
- Auto-update picks up posts made in another tab, no more often than every 10
  seconds.
- If the browser blocks storage, pages still work and posts last until reload.

## Sharing it

- `README.md`: quick start, renaming and adding boards, changing themes, hosting
  the static files, and connecting a server, including what the server must do
  safely (validation, escaping, upload checks, tripcodes, rate limits, moderation).
- MIT licence.
- Original SVG logo and generated placeholder images.

## Checking it

- Automated tests for text formatting (including hostile input) and demo posting
  rules, using Node's built-in test runner. Node is needed only to run tests.
- A browser pass over every page, opened from disk, at desktop and phone widths,
  in all three themes.

## Done when

1. Opening `index.html` from disk, a visitor can browse boards, start a thread,
   reply with an image, reload and still see it.
2. Editing `js/config.js` alone renames the site and adds a board that works.
3. Hostile text in any post field appears as plain text.
4. Every page is comfortable to use on a phone.

## Left to the builder

Exact colours and spacing, sample board names and text, shortcut keys, and how
files under `js/features/` are split.
