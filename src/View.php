<?php
declare(strict_types=1);

/** HTML for the public pages. Every value from the database goes through e() or Format. */
final class View
{
    private ?string $captchaScript = null;
    private bool $math = false;
    private bool $drawing = false;

    public function __construct(public App $app, public ?array $staff)
    {
    }

    private function e(string|int $value): string
    {
        return Format::e((string) $value);
    }

    /** Translated and escaped. Values given in $html are inserted as they are, so escape them first. */
    private function t(string $english, array $html = []): string
    {
        $text = $this->e(Lang::translate($english));
        foreach ($html as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }

    private function u(string $path = ''): string
    {
        return $this->e($this->app->url($path));
    }

    private function asset(string $path): string
    {
        return $this->e($this->app->asset($path));
    }

    private function link(string $path, string $label): string
    {
        return "<a href=\"{$this->u($path)}\">$label</a>";
    }

    public function layout(string $title, string $content, array $options = []): string
    {
        $options += ['theme' => 'peach', 'class' => 'plain', 'board' => '', 'thread' => 0, 'nav' => true];
        $site = $this->app->setting('site', 'Channel');
        $top = $bottom = '';
        if ($options['nav']) {
            $nav = $this->boardList();
            $home = $this->link('', $this->t('Home'));
            $manage = $this->staff ? '[' . $this->link('admin', $this->t('Manage')) . '] ' : '';
            $top = "<div id=\"boardNavDesktop\" class=\"boardNav\"><span class=\"boardList\">$nav</span><span class=\"navRight\">$manage<span data-slot=\"tools\"></span>[$home]</span></div>";
            $bottom = "<div class=\"boardNav foot\"><span class=\"boardList\">$nav</span><span class=\"navRight\">[<a href=\"#top\">{$this->t('Top')}</a>] [$home]</span></div>";
        }
        $strings = Lang::script()
            ? '<script type="application/json" id="strings">' . json_encode(Lang::script(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>'
            : '';
        $captcha = $this->captchaScript !== null ? '<script src="' . $this->e($this->captchaScript) . '" async defer></script>' : '';
        // The maths and drawing scripts are loaded only on pages that use them.
        $extras = '';
        if ($this->math) {
            $extras .= "<link rel=\"stylesheet\" href=\"{$this->asset('vendor/katex/katex.min.css')}?v=" . App::VERSION . '">'
                . "<script src=\"{$this->asset('vendor/katex/katex.min.js')}?v=" . App::VERSION . '" defer></script>';
        }
        if ($this->drawing) {
            $extras .= "<script src=\"{$this->asset('js/draw.js')}?v=" . App::VERSION . '" defer></script>';
        }
        return '<!doctype html><html lang="' . Lang::current() . '" data-theme="' . $options['theme'] . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $this->e($title) . ($title === $site ? '' : ' - ' . $this->e($site)) . '</title>'
            . "<link rel=\"stylesheet\" href=\"{$this->asset('css/channel.css')}?v=" . App::VERSION . '">'
            . "<link rel=\"icon\" href=\"{$this->asset('img/icon.svg')}\">"
            . "<script src=\"{$this->asset('js/theme.js')}?v=" . App::VERSION . '"></script>'
            . "$extras<script src=\"{$this->asset('js/channel.js')}?v=" . App::VERSION . "\" defer></script>$captcha</head>"
            . "<body id=\"top\" class=\"{$options['class']}\" data-base=\"{$this->e($this->app->prefix())}\" data-board=\"{$this->e($options['board'])}\" data-thread=\"{$options['thread']}\">"
            . "$top{$this->flash()}$content$bottom{$this->footer()}$strings"
            . '<div id="bottom"></div></body></html>';
    }

    /** A one-time confirmation after a staff action. */
    private function flash(): string
    {
        if ($this->staff === null || empty($_SESSION['flash'])) {
            return '';
        }
        $text = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return '<div class="notice" role="status">' . $this->e($text) . '</div>';
    }

    private function footer(): string
    {
        $languages = [];
        foreach (Lang::available() as $code => $name) {
            $languages[] = $code === Lang::current()
                ? "<strong lang=\"$code\">{$this->e($name)}</strong>"
                : "<a lang=\"$code\" hreflang=\"$code\" rel=\"nofollow\" href=\"{$this->u("language/$code")}\">{$this->e($name)}</a>";
        }
        $project = '<a href="' . $this->e(App::REPOSITORY) . '" rel="noopener" target="_blank">Channel</a>';
        $manage = $this->staff ? ' &bull; ' . $this->link('admin', $this->t('Manage')) : '';
        return '<div class="footer">' . $this->link('rules', $this->t('Rules')) . ' &bull; ' . $this->link('faq', $this->t('FAQ')) . $manage
            . '<div class="languages">' . implode(' &middot; ', $languages) . '</div>'
            . '<small class="credit">' . $this->t('Running {channel} v{version}.', ['channel' => $project, 'version' => App::VERSION])
            . ' ' . $this->e(App::COPYRIGHT) . '.</small></div>';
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
        $themes = ['' => $this->t('Board default'), 'peach' => $this->t('Peach'), 'blue' => $this->t('Blue'), 'grey' => $this->t('Grey'), 'dark' => $this->t('Dark')];
        foreach ($themes as $value => $label) {
            $options .= "<option value=\"$value\">$label</option>";
        }
        return "<label class=\"styleChanger js-only\">{$this->t('Style:')} <select data-style>$options</select></label>";
    }

    private function header(array $board): string
    {
        $description = $board['description'] !== '' ? "<div class=\"boardSubtitle\">{$this->e($board['description'])}</div>" : '';
        // Any picture placed in public/img/banners is shown at random; otherwise a plain placeholder.
        // (GLOB_BRACE would be shorter, but some systems such as Alpine Linux do not have it.)
        $banners = array_values(preg_grep('/\.(png|jpe?g|gif|webp|svg)$/i', glob(dirname($this->app->config['uploads']) . '/img/banners/*') ?: []));
        $banner = $banners ? '<img class="banner" src="' . $this->asset('img/banners/' . rawurlencode(basename($banners[array_rand($banners)]))) . '" width="300" height="100" alt="">'
            : '<div class="banner placeholder"><b>Channel</b><small>v' . App::VERSION . '</small></div>';
        return "<div class=\"boardBanner\">$banner<div class=\"boardTitle\">/{$board['id']}/ - {$this->e($board['title'])}</div>$description</div><hr class=\"abovePostForm\">";
    }

    private function news(): string
    {
        $news = trim($this->app->setting('news'));
        return $news === '' ? '' : '<div class="blotter">' . nl2br($this->e($news)) . '</div><hr>';
    }

    private function verification(): string
    {
        $provider = $this->app->captcha->active();
        if ($provider['id'] === 'builtin') {
            return "<img class=\"captcha\" src=\"{$this->u('captcha')}\" width=\"210\" height=\"66\" alt=\"{$this->t('Verification code')}\" title=\"{$this->t('Click for a new code')}\">"
                . "<br><input name=\"captcha\" aria-label=\"{$this->t('Verification code')}\" autocomplete=\"off\" required placeholder=\"{$this->t('Type the code')}\">";
        }
        $this->captchaScript = $provider['script'];
        return "<div class=\"captchaWidget\" data-object=\"{$this->e($provider['object'])}\" data-sitekey=\"{$this->e($provider['site_key'])}\"></div>"
            . "<noscript>{$this->t('This check needs JavaScript.')}</noscript>";
    }

    private function postForm(array $board, int $thread, string $password): string
    {
        $staff = $this->app->mod->can($this->staff, 'delete', $board['id']);
        $row = fn (string $label, string $field) => "<tr><th>$label</th><td>$field</td></tr>";
        $name = $board['forced_anon'] ? '' : $row($this->t('Name'), "<input name=\"name\" aria-label=\"{$this->t('Name')}\" maxlength=\"100\" placeholder=\"{$this->e($board['default_name'])}\">");
        $subject = "<input name=\"subject\" aria-label=\"{$this->t('Subject')}\" maxlength=\"100\"> <button>{$this->t('Post')}</button>";
        $captcha = $board['captcha'] && !$staff ? $row($this->t('Verification'), $this->verification()) : '';
        $accept = 'image/jpeg,image/png,image/gif,image/webp' . ($board['video'] ? ',video/webm,video/mp4' : '');
        $spoiler = $board['spoilers'] ? " <label><input type=\"checkbox\" name=\"spoiler\" value=\"1\"> {$this->t('Spoiler')}</label>" : '';
        $capcode = $staff ? $row($this->t('Staff'), "<label><input type=\"checkbox\" name=\"capcode\" value=\"1\"> {$this->t('Post with my capcode')}</label>") : '';
        $types = $board['video'] ? 'JPEG, PNG, GIF, WebP, WebM, MP4' : 'JPEG, PNG, GIF, WebP';
        $limit = $this->t('{types}, up to {size}.', ['types' => $types, 'size' => Media::size($board['max_file'])]);
        $read = $this->t('Read the {rules} and {faq} before posting.', ['rules' => $this->link('rules', $this->t('Rules')), 'faq' => $this->link('faq', $this->t('FAQ'))]);
        $oekaki = '';
        if ($board['drawing']) {
            $this->drawing = true;
            $side = fn (string $name, string $label) => "<input type=\"number\" data-oekaki-$name value=\"400\" min=\"16\" max=\"1200\" aria-label=\"$label\">";
            $oekaki = "<tr class=\"oekaki js-only\"><th>Oekaki</th><td>{$side('width', $this->t('Width'))} &times; {$side('height', $this->t('Height'))} "
                . "<button type=\"button\" data-draw>{$this->t('Draw')}</button> <button type=\"button\" data-draw-clear>{$this->t('Clear')}</button></td></tr>";
        }
        $formulas = $maths = '';
        if ($board['math']) {
            $this->math = true;
            $formulas = '<div class="mathPreview" aria-live="polite"></div>';
            $maths = '<li>' . $this->t('Maths: {inline} within a line, {block} on its own.', ['inline' => '[math]x^2[/math]', 'block' => '[eqn]x^2[/eqn]']) . '</li>';
        }
        $toggle = $thread ? $this->t('Post a Reply') : $this->t('Start a New Thread');
        return "<div class=\"togglePostForm js-only\">[<a href=\"#postForm\" data-toggle-form>$toggle</a>]</div>"
            . "<form id=\"postForm\" class=\"postForm\" method=\"post\" action=\"{$this->u('post')}\" enctype=\"multipart/form-data\" data-max=\"{$board['max_comment']}\">"
            . "<input type=\"hidden\" name=\"board\" value=\"{$board['id']}\"><input type=\"hidden\" name=\"resto\" value=\"$thread\"><table>"
            . $name
            // Sent as "options" so that browsers do not fill in the visitor's real address.
            . $row($this->t('Email'), "<input name=\"options\" aria-label=\"{$this->t('Email')}\" maxlength=\"100\" autocomplete=\"off\" placeholder=\"{$this->t('[don\'t put your personal email in here.]')}\">")
            . $row($this->t('Subject'), $subject)
            . $row($this->t('Comment'), "<textarea name=\"comment\" aria-label=\"{$this->t('Comment')}\" rows=\"4\" maxlength=\"{$board['max_comment']}\"></textarea><div class=\"counter\" aria-live=\"polite\"></div>$formulas")
            . $captcha
            . $oekaki
            . $row($this->t('File'), "<input type=\"file\" name=\"file\" aria-label=\"{$this->t('File')}\" accept=\"$accept\"" . ($thread ? '' : ' required') . ">$spoiler<div class=\"preview\"></div>")
            . $capcode
            . $row($this->t('Password'), "<input name=\"password\" aria-label=\"{$this->t('Deletion password')}\" type=\"password\" maxlength=\"64\" value=\"{$this->e($password)}\"> <small>{$this->t('(to delete your post)')}</small>")
            . "<tr><td colspan=\"2\"><ul class=\"formRules\"><li>$limit</li><li>$read</li>$maths</ul>"
            . '<div class="formError" role="alert"></div></td></tr></table></form>';
    }

    private function flag(string $code): string
    {
        $name = $code === '' ? '' : Geo::name($code);
        if ($name === '') {
            return '';
        }
        return ' <img class="flagIcon" src="' . $this->asset('img/flags/' . strtolower($code) . '.svg') . "\" width=\"16\" height=\"12\" alt=\"{$this->e($code)}\" title=\"{$this->e($name)}\">";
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
                $file = "<div class=\"file\"><span class=\"fileDeleted\">{$this->t('File deleted.')}</span></div>";
            } else {
                $src = $this->asset("uploads/$id/{$post['tim']}{$post['ext']}");
                [$thumb, $tw, $th] = $post['spoiler']
                    ? [$this->asset('img/spoiler.svg'), 100, 100]
                    : [$this->asset("uploads/$id/{$post['tim']}s.jpg"), $post['tn_w'], $post['tn_h']];
                $full = $post['filename'] . $post['ext'];
                $label = $post['spoiler'] ? $this->t('Spoiler file') : $this->e(mb_strlen($post['filename']) > 35 ? mb_substr($post['filename'], 0, 30) . '(...)' . $post['ext'] : $full);
                $meta = Media::size($post['fsize']) . ", {$post['w']}x{$post['h']}";
                $file = "<div class=\"file\"><div class=\"fileText\">{$this->t('File:')} <a href=\"$src\" target=\"_blank\" title=\"{$this->e($full)}\" download=\"{$this->e($full)}\">$label</a> ($meta)</div>"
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
        $name .= $this->flag($post['country']);
        $flags = '';
        if ($opening) {
            $flags .= $thread['sticky'] ? " <span class=\"flag\" title=\"{$this->t('Sticky thread')}\">[{$this->t('Sticky')}]</span>" : '';
            $flags .= $thread['archived_at'] !== null ? " <span class=\"flag\">[{$this->t('Archived')}]</span>"
                : ($thread['closed'] ? " <span class=\"flag\">[{$this->t('Closed')}]</span>" : '');
        }
        $anchor = $onIndex ? "$threadUrl#p$no" : "#p$no";
        $quote = $onIndex ? "$threadUrl#q$no" : "#q$no";
        $reply = $opening && $onIndex ? " &nbsp; <span>[<a class=\"replylink\" href=\"$threadUrl\">{$this->t('Reply')}</a>]</span>" : '';
        $mod = $this->app->mod->can($this->staff, 'delete', $id) ? " [<a class=\"modlink\" href=\"{$this->u("admin/post/$id/$no")}\">{$this->t('Mod')}</a>]" : '';
        $check = $selectable ? "<input type=\"checkbox\" name=\"ids[]\" value=\"$no\" aria-label=\"{$this->t('Select post {n}', ['n' => $no])}\"> " : '';
        $subject = $post['subject'] !== '' ? '<span class="subject">' . $this->e($post['subject']) . '</span> ' : '';
        $date = date('m/d/y(D)H:i:s', $post['time']);
        $info = "<div class=\"postInfo\">$check$subject<span class=\"nameBlock\">$name</span> <span class=\"dateTime\" data-utc=\"{$post['time']}\">$date</span> "
            . "<span class=\"postNum\"><a href=\"$anchor\" title=\"{$this->t('Link to this post')}\">No.</a><a href=\"$quote\" data-quote=\"$no\" title=\"{$this->t('Reply to this post')}\">$no</a>$flags$reply</span>$mod</div>";
        $this->math = $this->math || $board['math'];
        $message = '<blockquote class="postMessage">' . Format::render($post['comment'], $id, $this->app->boards->link(...), $board['spoilers'], $board['math']) . '</blockquote>';

        $class = $opening ? 'op' : 'reply';
        $inner = $opening ? $file . $info . $message : $info . $file . $message;
        $arrows = $opening ? '' : '<div class="sideArrows" aria-hidden="true">&gt;&gt;</div>';
        return "<div class=\"postContainer {$class}Container\" id=\"pc$no\">$arrows<div class=\"post $class\" id=\"p$no\">$inner</div></div>";
    }

    private function deleteBar(): string
    {
        $token = $this->staff ? '<input type="hidden" name="token" value="' . $this->e($_SESSION['token'] ?? '') . '">' : '';
        return "$token<div class=\"bottomCtrl\">{$this->t('Delete Post:')} <label>[<input type=\"checkbox\" name=\"file_only\" value=\"1\"> {$this->t('File Only')}]</label> "
            . "<input type=\"password\" name=\"password\" maxlength=\"64\" placeholder=\"{$this->t('Password')}\" aria-label=\"{$this->t('Deletion password')}\"> "
            . "<button name=\"action\" value=\"delete\" data-confirm=\"{$this->t('This cannot be undone. Continue?')}\">{$this->t('Delete')}</button> <button name=\"action\" value=\"report\">{$this->t('Report')}</button><br>"
            . $this->styleSelector() . '</div>';
    }

    private function omitted(string $board, array $thread): string
    {
        $n = $thread['omitted_replies'];
        $i = $thread['omitted_images'];
        $replies = $n === 1 ? $this->t('1 reply') : $this->t('{n} replies', ['n' => $n]);
        $images = $i === 1 ? $this->t('1 image') : $this->t('{n} images', ['n' => $i]);
        $link = "<a class=\"replylink\" data-expand href=\"{$this->u("$board/thread/{$thread['no']}")}\">{$this->t('Click here')}</a>";
        $text = $i > 0
            ? $this->t('{replies} and {images} omitted. {link} to view.', ['replies' => $replies, 'images' => $images, 'link' => $link])
            : $this->t('{replies} omitted. {link} to view.', ['replies' => $replies, 'link' => $link]);
        return "<span class=\"summary\">$text</span>";
    }

    public function board(array $board, array $index, string $password): string
    {
        $id = $board['id'];
        $catalog = $this->link("$id/catalog", $this->t('Catalog'));
        $archive = $this->link("$id/archive", $this->t('Archive'));
        $html = $this->header($board) . $this->postForm($board, 0, $password) . '<hr>' . $this->news()
            . "<div class=\"navLinks\"><input type=\"search\" class=\"js-only\" data-op-search data-catalog=\"{$this->u("$id/catalog")}\" placeholder=\"{$this->t('Search OPs...')}\" aria-label=\"{$this->t('Search opening posts')}\"> [$catalog] [$archive]</div><hr>"
            . "<form id=\"delform\" method=\"post\" action=\"{$this->u('delete')}\"><input type=\"hidden\" name=\"board\" value=\"$id\"><div class=\"board\">";
        foreach ($index['threads'] as $thread) {
            $html .= "<div class=\"thread\" id=\"t{$thread['no']}\">";
            foreach ($thread['posts'] as $i => $post) {
                $html .= $this->post($board, $post, $thread, true);
                if ($i === 0 && $thread['omitted_replies'] > 0) {
                    $html .= $this->omitted($id, $thread);
                }
            }
            $html .= '</div><hr>';
        }
        if (!$index['threads']) {
            $html .= "<p class=\"empty\">{$this->t('No threads yet. Start the first one.')}</p><hr>";
        }
        $html .= '</div>' . $this->deleteBar() . '</form>';

        $page = $index['page'];
        $url = fn (int $n) => $this->u($n === 1 ? "$id/" : "$id/$n");
        $pages = $page > 1 ? "<a class=\"step\" href=\"{$url($page - 1)}\">{$this->t('Previous')}</a>" : '';
        for ($n = 1; $n <= $index['pages']; $n++) {
            $pages .= $n === $page ? " [<strong>$n</strong>]" : " [<a href=\"{$url($n)}\">$n</a>]";
        }
        $pages .= $page < $index['pages'] ? " <a class=\"step\" href=\"{$url($page + 1)}\">{$this->t('Next')}</a>" : '';
        $html .= "<nav class=\"pagelist\">$pages <span class=\"cataloglink\">$catalog $archive</span></nav>";
        return $this->layout("/$id/ - {$board['title']}", $html, ['theme' => $this->theme($board), 'class' => 'is_index', 'board' => $id]);
    }

    public function thread(array $board, array $thread, string $password): string
    {
        $id = $board['id'];
        $no = $thread['no'];
        $open = $thread['archived_at'] === null && (!$thread['closed'] || $this->app->mod->can($this->staff, 'delete', $id));
        $posters = count(array_unique(array_filter(array_column($thread['posts'], 'ip'))));
        $stats = "<span class=\"threadStats\"><span title=\"{$this->t('Replies')}\" data-stat=\"replies\">{$thread['replies']}</span> / "
            . "<span title=\"{$this->t('Images')}\" data-stat=\"images\">{$thread['images']}</span> / <span title=\"{$this->t('Posters')}\">$posters</span></span>";
        $nav = fn (string $jump, string $label) => '<div class="navLinks">[' . $this->link("$id/", $this->t('Return')) . '] [' . $this->link("$id/catalog", $this->t('Catalog')) . "] [<a href=\"#$jump\">$label</a>]"
            . ($thread['archived_at'] === null ? " <span class=\"js-only\">[<a href=\"#\" data-update>{$this->t('Update')}</a>] <label>[<input type=\"checkbox\" data-auto> {$this->t('Auto')}]</label> <span data-status></span></span>" : '')
            . " $stats</div>";
        $closed = $thread['archived_at'] !== null ? $this->t('This thread is archived. You cannot reply.') : $this->t('This thread is closed.');
        $html = $this->header($board)
            . ($open ? $this->postForm($board, $no, $password) : "<div class=\"closedNotice\">$closed</div>")
            . '<hr>' . $this->news() . $nav('bottom', $this->t('Bottom')) . '<hr>'
            . "<form id=\"delform\" method=\"post\" action=\"{$this->u('delete')}\"><input type=\"hidden\" name=\"board\" value=\"$id\"><div class=\"board\"><div class=\"thread\" id=\"t$no\">";
        foreach ($thread['posts'] as $post) {
            $html .= $this->post($board, $post, $thread, false);
        }
        $html .= '</div></div><hr>' . $nav('top', $this->t('Top')) . $this->deleteBar() . '</form>';
        $first = $thread['posts'][0];
        $title = $first['subject'] !== '' ? $first['subject'] : mb_substr(trim(preg_replace('/\s+/', ' ', $first['comment'])), 0, 50);
        return $this->layout("/$id/ - " . ($title !== '' ? $title : __('Thread {n}', ['n' => $no])), $html,
            ['theme' => $this->theme($board), 'class' => 'is_thread', 'board' => $id, 'thread' => $no]);
    }

    private function teaser(array $post, int $length = 160): string
    {
        $comment = preg_replace('~\[(math|eqn)\].*?\[/\1\]~is', '[' . __('formula') . ']', $post['comment']);
        $text = trim(preg_replace('~\[/?(spoiler|code)\]~i', '', preg_replace('~\[spoiler\].*?(\[/spoiler\]|$)~is', '[' . __('hidden') . ']', $comment)));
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
        $select = function (string $name, string $label, array $options): string {
            $html = '';
            foreach ($options as $value => $text) {
                $html .= "<option value=\"$value\">$text</option>";
            }
            return "<label>$label <select data-$name>$html</select></label> ";
        };
        $html = $this->header($board)
            . '<div class="navLinks">[' . $this->link("$id/", $this->t('Return')) . '] [' . $this->link("$id/archive", $this->t('Archive')) . ']</div><hr>'
            . '<div class="catalogControls js-only">'
            . $select('sort', $this->t('Sort By:'), ['bumped' => $this->t('Bump order'), 'last' => $this->t('Last reply'), 'no' => $this->t('Creation date'), 'replies' => $this->t('Reply count')])
            . $select('size', $this->t('Image Size:'), ['small' => $this->t('Small'), 'large' => $this->t('Large')])
            . $select('teaser', $this->t('Show OP Comment:'), ['on' => $this->t('On'), 'off' => $this->t('Off')])
            . "<label>{$this->t('Search:')} <input type=\"search\" data-search></label></div><div id=\"threads\" class=\"catalog small\">";
        foreach ($threads as $i => $thread) {
            $last = (int) $this->app->db->one('SELECT MAX(no) AS n FROM posts WHERE board = ? AND thread = ?', [$id, $thread['no']])['n'];
            $marks = ($thread['sticky'] ? " [{$this->t('Sticky')}]" : '') . ($thread['closed'] ? " [{$this->t('Closed')}]" : '');
            $html .= "<div class=\"card\" data-bumped=\"$i\" data-sticky=\"{$thread['sticky']}\" data-no=\"{$thread['no']}\" data-replies=\"{$thread['replies']}\" data-last=\"$last\">"
                . "<a href=\"{$this->u("$id/thread/{$thread['no']}")}\"><img class=\"cardThumb\" src=\"{$this->thumb($id, $thread)}\" alt=\"{$this->t('Thread {n}', ['n' => $thread['no']])}\" loading=\"lazy\"></a>"
                . "<div class=\"meta\">R: <b>{$thread['replies']}</b> / I: <b>{$thread['images']}</b>$marks{$this->flag($thread['country'])}</div><div class=\"teaser\">{$this->teaser($thread)}</div></div>";
        }
        $html .= ($threads ? '' : "<p class=\"empty\">{$this->t('No threads yet.')}</p>") . '</div><hr>';
        return $this->layout("/$id/ - " . __('Catalog'), $html, ['theme' => $this->theme($board), 'class' => 'is_catalog', 'board' => $id]);
    }

    public function archive(array $board): string
    {
        $id = $board['id'];
        $threads = $this->app->boards->archive($id);
        $note = $this->t('Threads in the archive are read-only and are removed after {days} days. There are {n} now.', ['days' => $board['archive_days'], 'n' => count($threads)]);
        $html = $this->header($board)
            . '<div class="navLinks">[' . $this->link("$id/", $this->t('Return')) . '] [' . $this->link("$id/catalog", $this->t('Catalog')) . ']</div><hr>'
            . "<p class=\"center\">$note</p><table class=\"listing\"><tr><th>No.</th><th>{$this->t('Excerpt')}</th><th></th></tr>";
        foreach ($threads as $thread) {
            $html .= "<tr><td>{$thread['no']}</td><td>{$this->teaser($thread, 100)}</td><td>[" . $this->link("$id/thread/{$thread['no']}", $this->t('View')) . ']</td></tr>';
        }
        $html .= '</table><hr>';
        return $this->layout("/$id/ - " . __('Archive'), $html, ['theme' => $this->theme($board), 'class' => 'is_archive', 'board' => $id]);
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
            $mark = $board['nsfw'] ? " <sup title=\"{$this->t('Not safe for work')}\">{$this->t('NSFW')}</sup>" : '';
            $groups[$board['category']][] = "<li><a href=\"{$this->u($board['id'] . '/')}\" title=\"/{$board['id']}/\">{$this->e($board['title'])}</a>$mark</li>";
        }
        $columns = '';
        foreach ($groups as $category => $items) {
            $columns .= '<div class="column"><h3>' . $this->e((string) $category) . '</h3><ul>' . implode('', $items) . '</ul></div>';
        }
        $popular = '';
        foreach ($this->app->boards->popular() as $thread) {
            $board = $this->app->boards->get($thread['board']);
            $popular .= "<div class=\"popular\"><div class=\"popularBoard\">{$this->e($board['title'])}</div>"
                . "<a href=\"{$this->u("{$thread['board']}/thread/{$thread['no']}")}\"><img src=\"{$this->thumb($thread['board'], $thread)}\" alt=\"{$this->t('Thread {n}', ['n' => $thread['no']])}\"></a><div class=\"teaser\">{$this->teaser($thread, 100)}</div></div>";
        }
        $stats = $this->app->boards->stats();
        $stat = fn (string $label, string $value) => "<div class=\"stat\"><b>$label</b> $value</div>";
        $welcome = trim($this->app->setting('news'));
        $html = "<div id=\"doc\"><div class=\"siteName\"><h1>{$this->e($site)}</h1></div>"
            . ($welcome !== '' ? $this->box($this->t('News'), nl2br($this->e($welcome))) : '')
            . $this->box($this->t('Boards'), $columns !== '' ? $columns : "<p class=\"empty\">{$this->t('No boards yet. An admin can create one under Manage.')}</p>", 'boards')
            . $this->box($this->t('Popular Threads'), $popular !== '' ? "<div class=\"popularList\">$popular</div>" : "<p class=\"empty\">{$this->t('Nothing posted yet.')}</p>")
            . $this->box($this->t('Stats'), $stat($this->t('Total Posts:'), number_format($stats['posts'])) . $stat($this->t('Active Threads:'), number_format($stats['threads']))
                . $stat($this->t('Active Content:'), Media::size($stats['bytes'])), 'stats')
            . '</div>';
        return $this->layout($site, $html, ['class' => 'home', 'nav' => false]);
    }

    /** Rules and FAQ. The text is written by an admin and shown as plain text. */
    public function text(string $page): string
    {
        $title = $page === 'faq' ? __('FAQ') : __('Rules');
        $default = $page === 'faq'
            ? __("How do I reply?\nClick a post number, write your comment and press Post.\n\nWhat is sage?\nPut sage in the Email field to reply without moving the thread to the top.\n\nWhat is a tripcode?\nType name#password. It shows the same code each time so others can recognise you. Use name##password for a stronger one.\n\nHow is text formatted?\n>text is a quote. >>123 links to a post. >>>/board/ links to a board. [spoiler] and [code] tags also work.")
            : __("The owner of this site has not written the rules yet.\n\n1. Follow the law.\n2. Do not post personal information.\n3. No spam.");
        $text = nl2br($this->e($this->app->setting($page) ?: $default));
        return $this->layout($title, '<div id="doc">' . $this->box($this->e($title), $text) . '</div>');
    }

    public function message(string $text, ?array $link = null, ?string $back = null): string
    {
        $extra = $link ? "<p>[<a href=\"{$this->e($link[0])}\">{$this->e($link[1])}</a>]</p>" : '';
        // With JavaScript this goes back in history, which keeps what was typed.
        $extra .= $back !== null ? "<p>[<a href=\"{$this->e($back)}\" data-back>{$this->t('Go back')}</a>]</p>" : '';
        $body = '<p role="alert">' . $this->e($text) . "</p>$extra<p>[" . $this->link('', $this->t('Home')) . ']</p>';
        return $this->layout(__('Notice'), $this->box($this->t('Notice'), $body, 'narrow'), ['nav' => false]);
    }

    public function report(string $board, int $no): string
    {
        $options = '';
        foreach (Mod::REASONS as $reason) {
            $options .= "<label class=\"check\"><input type=\"radio\" name=\"reason\" value=\"{$this->e($reason)}\" required> {$this->t($reason)}</label>";
        }
        $form = "<form method=\"post\" action=\"{$this->u("report/$board/$no")}\" class=\"stack\">$options<button>{$this->t('Send report')}</button></form>";
        return $this->layout(__('Report'), $this->box($this->t('Report post No.{n} on /{board}/', ['n' => $no, 'board' => $board]), $form, 'narrow'), ['nav' => false]);
    }

    public function banned(array $bans, string $note): string
    {
        $html = $note !== '' ? '<p class="center" role="status">' . $this->e($note) . '</p>' : '';
        foreach ($bans as $ban) {
            $where = $ban['board'] === null ? $this->t('all boards') : "/{$this->e($ban['board'])}/";
            $until = $ban['expires'] === null ? $this->t('It does not expire.') : $this->t('It expires on {date}.', ['date' => date('Y-m-d H:i T', $ban['expires'])]);
            $heading = $ban['warning'] ? $this->t('You have been warned on {where}.', ['where' => $where]) : $this->t('You are banned on {where}.', ['where' => $where]);
            $body = "<p><b>$heading</b></p><blockquote>{$this->e($ban['reason'])}</blockquote>";
            if ($ban['warning']) {
                $body .= "<form method=\"post\" action=\"{$this->u('banned')}\"><button name=\"understood\" value=\"1\">{$this->t('I understand')}</button></form>";
            } else {
                $body .= "<p>$until</p>";
                $body .= $ban['appeal'] === null
                    ? "<form method=\"post\" action=\"{$this->u('banned')}\" class=\"stack\"><input type=\"hidden\" name=\"id\" value=\"{$ban['id']}\"><label>{$this->t('Your appeal')} <textarea name=\"appeal\" rows=\"4\" maxlength=\"1000\" required></textarea></label><button>{$this->t('Send appeal')}</button></form>"
                    : "<p>{$this->t('Your appeal is waiting for staff.')}</p>";
            }
            $html .= $this->box($ban['warning'] ? $this->t('Warning') : $this->t('Banned'), $body, 'narrow');
        }
        if (!$bans) {
            $html .= $this->box($this->t('Not banned'), "<p>{$this->t('You are not banned.')}</p><p>[" . $this->link('', $this->t('Home')) . ']</p>', 'narrow');
        }
        return $this->layout(__('Banned'), $html, ['nav' => false]);
    }
}
