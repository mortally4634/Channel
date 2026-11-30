<?php
declare(strict_types=1);

/** HTML for the public pages. Every value from the database goes through e() or Format. */
final class View
{
    public function __construct(public App $app, public ?array $staff)
    {
    }

    private function e(string|int $value): string
    {
        return Format::e((string) $value);
    }

    private function u(string $path = ''): string
    {
        return $this->e($this->app->url($path));
    }

    private function asset(string $path): string
    {
        return $this->e($this->app->asset($path));
    }

    public function layout(string $title, string $content, array $options = []): string
    {
        $options += ['theme' => 'peach', 'class' => 'plain', 'board' => '', 'thread' => 0, 'nav' => true];
        $site = $this->app->setting('site', 'Channel');
        $nav = $options['nav'] ? $this->boardList() : '';
        $manage = $this->staff ? "[<a href=\"{$this->u('admin')}\">Manage</a>] " : '';
        $top = $options['nav']
            ? "<div id=\"boardNavDesktop\" class=\"boardNav\"><span class=\"boardList\">$nav</span><span class=\"navRight\">$manage<span data-slot=\"tools\"></span>[<a href=\"{$this->u()}\">Home</a>]</span></div>"
            : '';
        $bottom = $options['nav']
            ? "<div class=\"boardNav foot\"><span class=\"boardList\">$nav</span><span class=\"navRight\">[<a href=\"#top\">Top</a>] [<a href=\"{$this->u()}\">Home</a>]</span></div>"
            : '';
        return '<!doctype html><html lang="en" data-theme="' . $options['theme'] . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $this->e($title) . ($title === $site ? '' : ' - ' . $this->e($site)) . '</title>'
            . "<link rel=\"stylesheet\" href=\"{$this->asset('css/channel.css')}\">"
            . "<link rel=\"icon\" href=\"{$this->asset('img/icon.svg')}\">"
            . "<script src=\"{$this->asset('js/theme.js')}\"></script>"
            . "<script src=\"{$this->asset('js/channel.js')}\" defer></script></head>"
            . "<body id=\"top\" class=\"{$options['class']}\" data-base=\"{$this->e($this->app->prefix())}\" data-board=\"{$this->e($options['board'])}\" data-thread=\"{$options['thread']}\">"
            . "$top$content$bottom"
            . "<div class=\"footer\"><a href=\"{$this->u('rules')}\">Rules</a> &bull; <a href=\"{$this->u('faq')}\">FAQ</a><br><small>Powered by Channel</small></div>"
            . '<div id="bottom"></div></body></html>';
    }

    private function boardList(): string
    {
        $groups = [];
        foreach ($this->app->boards->all() as $board) {
            $groups[$board['category']][] = "<a href=\"{$this->u($board['id'] . '/')}\" title=\"{$this->e($board['title'])}\">{$this->e($board['id'])}</a>";
        }
        return implode(' ', array_map(fn ($links) => '[' . implode(' / ', $links) . ']', $groups));
    }

    private function theme(array $board): string
    {
        return $board['nsfw'] ? 'peach' : 'blue';
    }

    private function styleSelector(): string
    {
        $options = '';
        foreach (['' => 'Board default', 'peach' => 'Peach', 'blue' => 'Blue', 'grey' => 'Grey', 'dark' => 'Dark'] as $value => $label) {
            $options .= "<option value=\"$value\">$label</option>";
        }
        return "<label class=\"styleChanger js-only\">Style: <select data-style>$options</select></label>";
    }

    private function header(array $board): string
    {
        $description = $board['description'] !== '' ? "<div class=\"boardSubtitle\">{$this->e($board['description'])}</div>" : '';
        // Any picture placed in public/img/banners is shown at random.
        $banners = glob(dirname($this->app->config['uploads']) . '/img/banners/*.{png,jpg,gif,webp,svg}', GLOB_BRACE) ?: [];
        $banner = $banners ? '<img class="banner" src="' . $this->asset('img/banners/' . rawurlencode(basename($banners[array_rand($banners)]))) . '" width="300" height="100" alt="">' : '';
        return "<div class=\"boardBanner\">$banner<div class=\"boardTitle\">/{$board['id']}/ - {$this->e($board['title'])}</div>$description</div><hr class=\"abovePostForm\">";
    }

    private function news(): string
    {
        $news = trim($this->app->setting('news'));
        return $news === '' ? '' : '<div class="blotter">' . nl2br($this->e($news)) . '</div><hr>';
    }

    private function postForm(array $board, int $thread, string $password): string
    {
        $staff = $this->app->mod->can($this->staff, 'delete', $board['id']);
        $row = fn (string $label, string $field, string $class = '') => "<tr class=\"$class\"><th>$label</th><td>$field</td></tr>";
        $name = $board['forced_anon'] ? '' : $row('Name', '<input name="name" aria-label="Name" maxlength="100" placeholder="' . $this->e($board['default_name']) . '">');
        $subject = '<input name="subject" aria-label="Subject" maxlength="100"> <button>Post</button>';
        $captcha = $board['captcha'] && !$staff ? $row('Verification',
            "<img class=\"captcha\" src=\"{$this->u('captcha')}\" width=\"210\" height=\"66\" alt=\"Verification code\" title=\"Click for a new code\">"
            . '<br><input name="captcha" aria-label="Verification code" autocomplete="off" required placeholder="Type the code">') : '';
        $accept = 'image/jpeg,image/png,image/gif,image/webp' . ($board['video'] ? ',video/webm,video/mp4' : '');
        $spoiler = $board['spoilers'] ? ' <label><input type="checkbox" name="spoiler" value="1"> Spoiler</label>' : '';
        $capcode = $staff ? $row('Staff', '<label><input type="checkbox" name="capcode" value="1"> Post with my role badge</label>') : '';
        $limit = Media::size($board['max_file']);
        $types = $board['video'] ? 'JPEG, PNG, GIF, WebP, WebM and MP4' : 'JPEG, PNG, GIF and WebP';
        $toggle = $thread ? 'Post a Reply' : 'Start a New Thread';
        return "<div class=\"togglePostForm js-only\">[<a href=\"#postForm\" data-toggle-form>$toggle</a>]</div>"
            . "<form id=\"postForm\" class=\"postForm\" method=\"post\" action=\"{$this->u('post')}\" enctype=\"multipart/form-data\" data-max=\"{$board['max_comment']}\">"
            . "<input type=\"hidden\" name=\"board\" value=\"{$board['id']}\"><input type=\"hidden\" name=\"resto\" value=\"$thread\"><table>"
            . $name
            . $row('Options', '<input name="options" aria-label="Options" maxlength="100" placeholder="sage">')
            . $row('Subject', $subject)
            . $row('Comment', "<textarea name=\"comment\" aria-label=\"Comment\" rows=\"4\" maxlength=\"{$board['max_comment']}\"></textarea><div class=\"counter\" aria-live=\"polite\"></div>")
            . $captcha
            . $row('File', "<input type=\"file\" name=\"file\" aria-label=\"File\" accept=\"$accept\"" . ($thread ? '' : ' required') . ">$spoiler<div class=\"preview\"></div>")
            . $capcode
            . $row('Password', '<input name="password" aria-label="Deletion password" type="password" maxlength="64" value="' . $this->e($password) . '"> <small>(to delete your post)</small>')
            . "<tr><td colspan=\"2\"><ul class=\"formRules\"><li>$types, up to $limit.</li><li>Read the <a href=\"{$this->u('rules')}\">Rules</a> and <a href=\"{$this->u('faq')}\">FAQ</a> before posting.</li></ul>"
            . '<div class="formError" role="alert"></div></td></tr></table></form>';
    }

    public function post(array $board, array $post, array $thread, bool $onIndex, bool $selectable = true): string
    {
        $id = $board['id'];
        $no = $post['no'];
        $opening = $no === $post['thread'];
        $threadUrl = $this->u("$id/thread/{$post['thread']}");

        $file = '';
        if ($post['ext'] !== '') {
            if ($post['filedeleted']) {
                $file = '<div class="file"><span class="fileDeleted">File deleted.</span></div>';
            } else {
                $src = $this->asset("uploads/$id/{$post['tim']}{$post['ext']}");
                [$thumb, $tw, $th] = $post['spoiler']
                    ? [$this->asset('img/spoiler.svg'), 100, 100]
                    : [$this->asset("uploads/$id/{$post['tim']}s.jpg"), $post['tn_w'], $post['tn_h']];
                $full = $post['filename'] . $post['ext'];
                $label = $post['spoiler'] ? 'Spoiler file' : (mb_strlen($post['filename']) > 35 ? mb_substr($post['filename'], 0, 30) . '(...)' . $post['ext'] : $full);
                $meta = Media::size($post['fsize']) . ", {$post['w']}x{$post['h']}";
                $file = "<div class=\"file\"><div class=\"fileText\">File: <a href=\"$src\" target=\"_blank\" title=\"{$this->e($full)}\" download=\"{$this->e($full)}\">{$this->e($label)}</a> ($meta)</div>"
                    . "<a class=\"fileThumb\" href=\"$src\" target=\"_blank\" data-w=\"{$post['w']}\" data-h=\"{$post['h']}\"><img src=\"$thumb\" width=\"$tw\" height=\"$th\" alt=\"$meta\" loading=\"lazy\"></a></div>";
            }
        }

        $name = '<span class="name">' . $this->e($post['name']) . '</span>';
        if ($post['trip'] !== '') {
            $name .= ' <span class="postertrip">' . $this->e($post['trip']) . '</span>';
        }
        if ($post['capcode'] !== '') {
            $name .= ' <strong class="capcode">## ' . $this->e(ucfirst($post['capcode'])) . '</strong>';
        }
        if ($post['poster_id'] !== '') {
            $name .= ' <span class="posterId">(ID: ' . $this->e($post['poster_id']) . ')</span>';
        }
        $flags = '';
        if ($opening) {
            $flags .= $thread['sticky'] ? ' <span class="flag" title="Sticky thread">[Sticky]</span>' : '';
            $flags .= $thread['archived_at'] !== null ? ' <span class="flag">[Archived]</span>' : ($thread['closed'] ? ' <span class="flag">[Closed]</span>' : '');
        }
        $anchor = $onIndex ? "$threadUrl#p$no" : "#p$no";
        $quote = $onIndex ? "$threadUrl#q$no" : "#q$no";
        $reply = $opening && $onIndex ? " &nbsp; <span>[<a class=\"replylink\" href=\"$threadUrl\">Reply</a>]</span>" : '';
        $mod = $this->app->mod->can($this->staff, 'delete', $id) ? " [<a class=\"modlink\" href=\"{$this->u("admin/post/$id/$no")}\">Mod</a>]" : '';
        $check = $selectable ? "<input type=\"checkbox\" name=\"ids[]\" value=\"$no\" aria-label=\"Select post $no\"> " : '';
        $subject = $post['subject'] !== '' ? '<span class="subject">' . $this->e($post['subject']) . '</span> ' : '';
        $date = date('m/d/y(D)H:i:s', $post['time']);
        $info = "<div class=\"postInfo\">$check$subject<span class=\"nameBlock\">$name</span> <span class=\"dateTime\" data-utc=\"{$post['time']}\">$date</span> "
            . "<span class=\"postNum\"><a href=\"$anchor\" title=\"Link to this post\">No.</a><a href=\"$quote\" data-quote=\"$no\" title=\"Reply to this post\">$no</a>$flags$reply</span>$mod</div>";
        $message = '<blockquote class="postMessage">' . Format::render($post['comment'], $id, $this->app->boards->link(...), $board['spoilers']) . '</blockquote>';

        $class = $opening ? 'op' : 'reply';
        $inner = $opening ? $file . $info . $message : $info . $file . $message;
        $arrows = $opening ? '' : '<div class="sideArrows" aria-hidden="true">&gt;&gt;</div>';
        return "<div class=\"postContainer {$class}Container\" id=\"pc$no\">$arrows<div class=\"post $class\" id=\"p$no\">$inner</div></div>";
    }

    private function deleteBar(): string
    {
        $token = $this->staff ? '<input type="hidden" name="token" value="' . $this->e($_SESSION['token'] ?? '') . '">' : '';
        return "$token<div class=\"bottomCtrl\">Delete Post: <label>[<input type=\"checkbox\" name=\"file_only\" value=\"1\"> File Only]</label> "
            . '<input type="password" name="password" maxlength="64" placeholder="Password" aria-label="Deletion password"> '
            . '<button name="action" value="delete">Delete</button> <button name="action" value="report">Report</button><br>'
            . $this->styleSelector() . '</div>';
    }

    public function board(array $board, array $index, string $password): string
    {
        $id = $board['id'];
        $html = $this->header($board) . $this->postForm($board, 0, $password) . '<hr>' . $this->news()
            . "<div class=\"navLinks\"><input type=\"search\" class=\"js-only\" data-op-search data-catalog=\"{$this->u("$id/catalog")}\" placeholder=\"Search OPs...\" aria-label=\"Search opening posts\"> [<a href=\"{$this->u("$id/catalog")}\">Catalog</a>] [<a href=\"{$this->u("$id/archive")}\">Archive</a>]</div><hr>"
            . "<form id=\"delform\" method=\"post\" action=\"{$this->u('delete')}\"><input type=\"hidden\" name=\"board\" value=\"$id\"><div class=\"board\">";
        foreach ($index['threads'] as $thread) {
            $html .= "<div class=\"thread\" id=\"t{$thread['no']}\">";
            foreach ($thread['posts'] as $i => $post) {
                $html .= $this->post($board, $post, $thread, true);
                if ($i === 0 && $thread['omitted_replies'] > 0) {
                    $images = $thread['omitted_images'] > 0 ? " and {$thread['omitted_images']} image" . ($thread['omitted_images'] === 1 ? '' : 's') : '';
                    $word = $thread['omitted_replies'] === 1 ? 'reply' : 'replies';
                    $html .= "<span class=\"summary\">{$thread['omitted_replies']} $word$images omitted. <a class=\"replylink\" data-expand href=\"{$this->u("$id/thread/{$thread['no']}")}\">Click here</a> to view.</span>";
                }
            }
            $html .= '</div><hr>';
        }
        if (!$index['threads']) {
            $html .= '<p class="empty">No threads yet. Start the first one.</p><hr>';
        }
        $html .= '</div>' . $this->deleteBar() . '</form>';

        $page = $index['page'];
        $link = fn (int $n) => $this->u($n === 1 ? "$id/" : "$id/$n");
        $pages = $page > 1 ? "<a class=\"step\" href=\"{$link($page - 1)}\">Previous</a>" : '';
        for ($n = 1; $n <= $index['pages']; $n++) {
            $pages .= $n === $page ? " [<strong>$n</strong>]" : " [<a href=\"{$link($n)}\">$n</a>]";
        }
        $pages .= $page < $index['pages'] ? " <a class=\"step\" href=\"{$link($page + 1)}\">Next</a>" : '';
        $html .= "<nav class=\"pagelist\">$pages <span class=\"cataloglink\"><a href=\"{$this->u("$id/catalog")}\">Catalog</a> <a href=\"{$this->u("$id/archive")}\">Archive</a></span></nav>";
        return $this->layout("/$id/ - {$board['title']}", $html, ['theme' => $this->theme($board), 'class' => 'is_index', 'board' => $id]);
    }

    public function thread(array $board, array $thread, string $password): string
    {
        $id = $board['id'];
        $no = $thread['no'];
        $open = $thread['archived_at'] === null && (!$thread['closed'] || $this->app->mod->can($this->staff, 'delete', $id));
        $posters = count(array_unique(array_filter(array_column($thread['posts'], 'ip'))));
        $stats = "<span class=\"threadStats\"><span title=\"Replies\" data-stat=\"replies\">{$thread['replies']}</span> / "
            . "<span title=\"Images\" data-stat=\"images\">{$thread['images']}</span> / <span title=\"Posters\">$posters</span></span>";
        $nav = fn (string $jump, string $label) => "<div class=\"navLinks\">[<a href=\"{$this->u("$id/")}\">Return</a>] [<a href=\"{$this->u("$id/catalog")}\">Catalog</a>] [<a href=\"#$jump\">$label</a>]"
            . ($thread['archived_at'] === null ? ' <span class="js-only">[<a href="#" data-update>Update</a>] <label>[<input type="checkbox" data-auto> Auto]</label> <span data-status></span></span>' : '')
            . " $stats</div>";
        $closed = $thread['archived_at'] !== null ? 'This thread is archived. You cannot reply.' : 'This thread is closed.';
        $html = $this->header($board)
            . ($open ? $this->postForm($board, $no, $password) : "<div class=\"closedNotice\">$closed</div>")
            . '<hr>' . $this->news() . $nav('bottom', 'Bottom') . '<hr>'
            . "<form id=\"delform\" method=\"post\" action=\"{$this->u('delete')}\"><input type=\"hidden\" name=\"board\" value=\"$id\"><div class=\"board\"><div class=\"thread\" id=\"t$no\">";
        foreach ($thread['posts'] as $post) {
            $html .= $this->post($board, $post, $thread, false);
        }
        $html .= '</div></div><hr>' . $nav('top', 'Top') . $this->deleteBar() . '</form>';
        $first = $thread['posts'][0];
        $title = $first['subject'] !== '' ? $first['subject'] : mb_substr(trim(preg_replace('/\s+/', ' ', $first['comment'])), 0, 50);
        return $this->layout("/$id/ - " . ($title !== '' ? $title : "Thread $no"), $html,
            ['theme' => $this->theme($board), 'class' => 'is_thread', 'board' => $id, 'thread' => $no]);
    }

    private function teaser(array $post, int $length = 160): string
    {
        $text = trim(preg_replace('~\[/?(spoiler|code)\]~i', '', preg_replace('~\[spoiler\].*?(\[/spoiler\]|$)~is', '[hidden]', $post['comment'])));
        $text = mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '...' : $text;
        $subject = $post['subject'] !== '' ? '<b>' . $this->e($post['subject']) . '</b>' . ($text !== '' ? ': ' : '') : '';
        return $subject . $this->e($text);
    }

    private function thumb(string $board, array $post): string
    {
        return match (true) {
            $post['ext'] === '' || (bool) $post['filedeleted'] => $this->asset('img/nofile.svg'),
            (bool) $post['spoiler'] => $this->asset('img/spoiler.svg'),
            default => $this->asset("uploads/$board/{$post['tim']}s.jpg"),
        };
    }

    public function catalog(array $board): string
    {
        $id = $board['id'];
        $threads = $this->app->boards->catalog($id);
        $html = $this->header($board)
            . "<div class=\"navLinks\">[<a href=\"{$this->u("$id/")}\">Return</a>] [<a href=\"{$this->u("$id/archive")}\">Archive</a>]</div><hr>"
            . '<div class="catalogControls js-only"><label>Sort By: <select data-sort><option value="bumped">Bump order</option><option value="last">Last reply</option><option value="no">Creation date</option><option value="replies">Reply count</option></select></label> '
            . '<label>Image Size: <select data-size><option value="small">Small</option><option value="large">Large</option></select></label> '
            . '<label>Show OP Comment: <select data-teaser><option value="on">On</option><option value="off">Off</option></select></label> '
            . '<label>Search: <input type="search" data-search></label></div><div id="threads" class="catalog small">';
        foreach ($threads as $i => $t) {
            $last = (int) $this->app->db->one('SELECT MAX(no) AS n FROM posts WHERE board = ? AND thread = ?', [$id, $t['no']])['n'];
            $sticky = $t['sticky'] ? ' [Sticky]' : '';
            $closed = $t['closed'] ? ' [Closed]' : '';
            $html .= "<div class=\"card\" data-bumped=\"$i\" data-sticky=\"{$t['sticky']}\" data-no=\"{$t['no']}\" data-replies=\"{$t['replies']}\" data-last=\"$last\">"
                . "<a href=\"{$this->u("$id/thread/{$t['no']}")}\"><img class=\"cardThumb\" src=\"{$this->thumb($id, $t)}\" alt=\"Thread {$t['no']}\" loading=\"lazy\"></a>"
                . "<div class=\"meta\">R: <b>{$t['replies']}</b> / I: <b>{$t['images']}</b>$sticky$closed</div><div class=\"teaser\">{$this->teaser($t)}</div></div>";
        }
        $html .= ($threads ? '' : '<p class="empty">No threads yet.</p>') . '</div><hr>';
        return $this->layout("/$id/ - Catalog", $html, ['theme' => $this->theme($board), 'class' => 'is_catalog', 'board' => $id]);
    }

    public function archive(array $board): string
    {
        $id = $board['id'];
        $threads = $this->app->boards->archive($id);
        $days = $board['archive_days'];
        $html = $this->header($board)
            . "<div class=\"navLinks\">[<a href=\"{$this->u("$id/")}\">Return</a>] [<a href=\"{$this->u("$id/catalog")}\">Catalog</a>]</div><hr>"
            . "<p class=\"center\">Threads in the archive are read-only and are removed after $days days. There are " . count($threads) . ' now.</p>'
            . '<table class="listing"><tr><th>No.</th><th>Excerpt</th><th></th></tr>';
        foreach ($threads as $t) {
            $html .= "<tr><td>{$t['no']}</td><td>{$this->teaser($t, 100)}</td><td>[<a href=\"{$this->u("$id/thread/{$t['no']}")}\">View</a>]</td></tr>";
        }
        $html .= '</table><hr>';
        return $this->layout("/$id/ - Archive", $html, ['theme' => $this->theme($board), 'class' => 'is_archive', 'board' => $id]);
    }

    private function box(string $title, string $content, string $class = ''): string
    {
        return "<div class=\"box $class\"><h2>$title</h2><div class=\"boxcontent\">$content</div></div>";
    }

    public function home(): string
    {
        $site = $this->app->setting('site', 'Channel');
        $groups = [];
        foreach ($this->app->boards->all() as $board) {
            $mark = $board['nsfw'] ? ' <sup title="Not safe for work">NSFW</sup>' : '';
            $groups[$board['category']][] = "<li><a href=\"{$this->u($board['id'] . '/')}\" title=\"/{$board['id']}/\">{$this->e($board['title'])}</a>$mark</li>";
        }
        $columns = '';
        foreach ($groups as $category => $items) {
            $columns .= '<div class="column"><h3>' . $this->e((string) $category) . '</h3><ul>' . implode('', $items) . '</ul></div>';
        }
        $popular = '';
        foreach ($this->app->boards->popular() as $t) {
            $board = $this->app->boards->get($t['board']);
            $popular .= "<div class=\"popular\"><div class=\"popularBoard\">{$this->e($board['title'])}</div>"
                . "<a href=\"{$this->u("{$t['board']}/thread/{$t['no']}")}\"><img src=\"{$this->thumb($t['board'], $t)}\" alt=\"Thread {$t['no']}\"></a><div class=\"teaser\">{$this->teaser($t, 100)}</div></div>";
        }
        $stats = $this->app->boards->stats();
        $welcome = trim($this->app->setting('news'));
        $html = "<div id=\"doc\"><div class=\"logo\"><a href=\"{$this->u()}\"><img src=\"{$this->asset('img/logo.svg')}\" width=\"300\" height=\"80\" alt=\"\"></a><h1>{$this->e($site)}</h1></div>"
            . ($welcome !== '' ? $this->box('News', nl2br($this->e($welcome))) : '')
            . $this->box('Boards', $columns !== '' ? $columns : '<p class="empty">No boards yet. An admin can create one under Manage.</p>', 'boards')
            . $this->box('Popular Threads', $popular !== '' ? "<div class=\"popularList\">$popular</div>" : '<p class="empty">Nothing posted yet.</p>')
            . $this->box('Stats', "<div class=\"stat\"><b>Total Posts:</b> " . number_format($stats['posts']) . '</div><div class="stat"><b>Active Threads:</b> '
                . number_format($stats['threads']) . '</div><div class="stat"><b>Active Content:</b> ' . Media::size($stats['bytes']) . '</div>', 'stats')
            . '</div>';
        return $this->layout($site, $html, ['class' => 'home', 'nav' => false]);
    }

    /** Rules and FAQ. The text is written by an admin and shown as plain text. */
    public function text(string $page): string
    {
        $title = $page === 'faq' ? 'FAQ' : 'Rules';
        $default = $page === 'faq'
            ? "How do I reply?\nClick a post number, write your comment and press Post.\n\nWhat is sage?\nPut sage in Options to reply without moving the thread to the top.\n\nWhat is a tripcode?\nType name#password. It shows the same code each time so others can recognise you. Use name##password for a stronger one.\n\nHow is text formatted?\n>text is a quote. >>123 links to a post. >>>/board/ links to a board. [spoiler] and [code] tags also work."
            : "The owner of this site has not written the rules yet.\n\n1. Follow the law.\n2. Do not post personal information.\n3. No spam.";
        $text = nl2br($this->e($this->app->setting($page, $default)));
        return $this->layout($title, '<div id="doc">' . $this->box($title, $text) . '</div>');
    }

    public function message(string $text, ?array $link = null): string
    {
        $extra = $link ? "<p>[<a href=\"{$this->e($link[0])}\">{$this->e($link[1])}</a>]</p>" : '';
        $body = '<p role="alert">' . $this->e($text) . "</p>$extra<p>[<a href=\"{$this->u()}\">Home</a>]</p>";
        return $this->layout('Notice', $this->box('Notice', $body, 'narrow'), ['nav' => false]);
    }

    public function report(string $board, int $no): string
    {
        $options = '';
        foreach (Mod::REASONS as $reason) {
            $options .= "<label class=\"check\"><input type=\"radio\" name=\"reason\" value=\"{$this->e($reason)}\" required> {$this->e($reason)}</label>";
        }
        $form = "<form method=\"post\" action=\"{$this->u("report/$board/$no")}\" class=\"stack\">$options<button>Send report</button></form>";
        return $this->layout('Report', $this->box("Report post No.$no on /$board/", $form, 'narrow'), ['nav' => false]);
    }

    public function banned(array $bans, string $note): string
    {
        $html = $note !== '' ? '<p class="center" role="status">' . $this->e($note) . '</p>' : '';
        foreach ($bans as $ban) {
            $where = $ban['board'] === null ? 'all boards' : "/{$ban['board']}/";
            $until = $ban['expires'] === null ? 'It does not expire.' : 'It expires on ' . date('F j, Y \a\t H:i T', $ban['expires']) . '.';
            $body = '<p><b>' . ($ban['warning'] ? 'You have been warned' : 'You are banned') . " on {$this->e($where)}.</b></p><blockquote>{$this->e($ban['reason'])}</blockquote>";
            if ($ban['warning']) {
                $body .= "<form method=\"post\" action=\"{$this->u('banned')}\"><button name=\"understood\" value=\"1\">I understand</button></form>";
            } else {
                $body .= "<p>$until</p>";
                $body .= $ban['appeal'] === null
                    ? "<form method=\"post\" action=\"{$this->u('banned')}\" class=\"stack\"><input type=\"hidden\" name=\"id\" value=\"{$ban['id']}\"><label>Your appeal <textarea name=\"appeal\" rows=\"4\" maxlength=\"1000\" required></textarea></label><button>Send appeal</button></form>"
                    : '<p>Your appeal is waiting for staff.</p>';
            }
            $html .= $this->box($ban['warning'] ? 'Warning' : 'Banned', $body, 'narrow');
        }
        if (!$bans) {
            $html .= $this->box('Not banned', "<p>You are not banned.</p><p>[<a href=\"{$this->u()}\">Home</a>]</p>", 'narrow');
        }
        return $this->layout('Banned', $html, ['nav' => false]);
    }
}
