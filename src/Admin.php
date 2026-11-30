<?php
declare(strict_types=1);

/** Staff area. Every change is a POST carrying the session token, and Mod checks permission again. */
final class Admin
{
    public function __construct(private App $app, private View $view)
    {
    }

    private function e(mixed $value): string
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

    private function u(string $path): string
    {
        return $this->e($this->app->url($path));
    }

    private function input(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }

    private function redirect(string $path): void
    {
        header('Location: ' . $this->app->url($path), true, 302);
    }

    public function handle(string $page, string $ip): void
    {
        $posting = $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($page === 'login' && $posting) {
            $staff = $this->app->mod->login($this->input('username'), (string) ($_POST['password'] ?? ''), $ip);
            session_regenerate_id(true);
            $_SESSION['staff'] = $staff['id'];
            $_SESSION['auth'] = Mod::fingerprint($staff);
            $_SESSION['weak'] = strlen((string) ($_POST['password'] ?? '')) < 10;
            $_SESSION['token'] = bin2hex(random_bytes(24));
            $this->redirect('admin');
            return;
        }
        $staff = $this->view->staff;
        if ($staff === null) {
            if ($page !== '') {
                throw new UserError(__('Log in to use the staff area.'), 403);
            }
            echo $this->view->layout(__('Staff login'), $this->box($this->t('Staff login'),
                "<form method=\"post\" action=\"{$this->u('admin/login')}\" class=\"stack\"><label>{$this->t('Username')} <input name=\"username\" required autocomplete=\"username\"></label>"
                . "<label>{$this->t('Password')} <input type=\"password\" name=\"password\" required autocomplete=\"current-password\"></label><button>{$this->t('Log in')}</button></form>", 'narrow'), ['nav' => false]);
            return;
        }
        if ($posting) {
            if (!hash_equals($_SESSION['token'] ?? '', $this->input('token')) || $this->input('token') === '') {
                throw new UserError(__('Your session has changed. Go back, reload the page and try again.'), 403);
            }
            if ($page === 'logout') {
                $_SESSION = [];
                session_destroy();
                $this->redirect('admin');
                return;
            }
            if ($page === 'action') {
                $next = $this->act($staff);
                $_SESSION['flash'] = $this->done($this->input('do'));
                $this->redirect($next);
                return;
            }
            // Searches are posted so that addresses never appear in web server logs.
            if ($page !== 'search') {
                throw new UserError(__('That page does not exist.'), 404);
            }
        }
        $content = match (true) {
            $page === '' => $this->welcome($staff) . $this->reports($staff),
            $page === 'password' => $this->password(),
            $page === 'search' => $this->search($staff, $posting),
            $page === 'bans' => $this->bans($staff),
            $page === 'boards' => $this->boards($staff),
            $page === 'staff' => $this->staffPage($staff),
            $page === 'text' => $this->text($staff),
            $page === 'filters' => $this->filters($staff),
            $page === 'settings' => $this->settings($staff),
            $page === 'log' => $this->log(),
            preg_match('~^post/([a-z0-9]+)/(\d{1,12})$~', $page, $m) === 1 => $this->post($staff, $m[1], (int) $m[2]),
            default => throw new UserError(__('That page does not exist.'), 404),
        };
        $menu = ['' => $this->t('Reports'), 'search' => $this->t('Search')];
        if ($this->app->mod->can($staff, 'ban')) {
            $menu['bans'] = $this->t('Bans');
        }
        if ($this->app->mod->can($staff, 'manage')) {
            $menu += ['boards' => $this->t('Boards'), 'staff' => $this->t('Staff'), 'text' => $this->t('Site text'),
                'filters' => $this->t('Filters'), 'settings' => $this->t('Settings')];
        }
        $links = '';
        foreach ($menu + ['log' => $this->t('Log'), 'password' => $this->t('My password')] as $path => $label) {
            $links .= "[<a href=\"{$this->u(rtrim("admin/$path", '/'))}\">$label</a>] ";
        }
        $logout = $this->form('admin/logout', '<button>' . $this->t('Log out {name}', ['name' => $this->e($staff['username'])]) . '</button>');
        echo $this->view->layout(__('Manage'), "<div class=\"adminBar\">$links $logout</div><hr>$content");
    }

    private function box(string $title, string $content, string $class = ''): string
    {
        return "<div class=\"box $class\"><h2>$title</h2><div class=\"boxcontent\">$content</div></div>";
    }

    private function form(string $path, string $content, array $hidden = [], string $class = 'inline'): string
    {
        $fields = '';
        foreach ($hidden + ['token' => $_SESSION['token'] ?? ''] as $name => $value) {
            $fields .= "<input type=\"hidden\" name=\"$name\" value=\"{$this->e($value)}\">";
        }
        return "<form method=\"post\" action=\"{$this->u($path)}\" class=\"$class\">$fields$content</form>";
    }

    private function action(string $do, string $label, array $hidden = []): string
    {
        $confirm = in_array($do, ['delete', 'delete-file', 'block-file', 'delete-poster', 'staff-remove', 'unban'], true)
            ? " data-confirm=\"{$this->t('This cannot be undone. Continue?')}\"" : '';
        return $this->form('admin/action', "<button$confirm>$label</button>", ['do' => $do] + $hidden);
    }

    private function options(array $options, string $selected = ''): string
    {
        $html = '';
        foreach ($options as $value => $label) {
            $on = (string) $value === $selected ? ' selected' : '';
            $html .= "<option value=\"{$this->e($value)}\"$on>$label</option>";
        }
        return $html;
    }

    private function table(array $headings, array $rows, string $empty): string
    {
        if (!$rows) {
            return "<p class=\"empty\">$empty</p>";
        }
        $html = '<div class="scroll"><table class="listing"><tr><th>' . implode('</th><th>', $headings) . '</th></tr>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . implode('</td><td>', $row) . '</td></tr>';
        }
        return "$html</table></div>";
    }

    private function demand(array $staff, string $power, ?string $board = null): void
    {
        if (!$this->app->mod->can($staff, $power, $board)) {
            throw new UserError(__('You do not have permission to do that.'), 403);
        }
    }

    /** What to tell the staff member once an action has worked. */
    private function done(string $action): string
    {
        return match ($action) {
            'delete', 'delete-poster', 'block-file' => __('Deleted.'),
            'delete-file' => __('File deleted.'),
            'ban', 'ban-address' => __('Ban saved.'),
            'unban' => __('Ban lifted.'),
            'move' => __('Thread moved.'),
            'password' => __('Your password has been changed.'),
            default => __('Saved.'),
        };
    }

    /** Warnings and first steps shown above the report queue. */
    private function welcome(array $staff): string
    {
        $html = '';
        if (!empty($_SESSION['weak'])) {
            $link = "<a href=\"{$this->u('admin/password')}\">{$this->t('Change it now')}</a>";
            $html .= '<div class="notice warning" role="alert">' . $this->t('Your password is weak. {link}.', ['link' => $link]) . '</div>';
        }
        $todo = $this->app->mod->todo();
        if (!$this->app->mod->can($staff, 'manage') || !in_array(false, $todo, true)) {
            return $html;
        }
        $steps = [
            'site' => ['admin/text', $this->t('Give your site a name')],
            'rules' => ['admin/text', $this->t('Write your rules')],
            'staff' => ['admin/staff', $this->t('Add another staff member')],
        ];
        $items = '';
        foreach ($steps as $key => [$page, $label]) {
            $items .= $todo[$key] ? "<li class=\"done\">&#10003; <s>$label</s></li>" : "<li>&#9744; <a href=\"{$this->u($page)}\">$label</a></li>";
        }
        return $html . $this->box($this->t('Getting started'), "<ul class=\"checklist\">$items</ul>"
            . "<p><a href=\"{$this->u('admin/boards')}\">{$this->t('Add or change boards')}</a></p>", 'narrow');
    }

    private function password(): string
    {
        $field = fn (string $name, string $label, string $kind) => "<label>$label <input type=\"password\" name=\"$name\" required autocomplete=\"$kind\"></label>";
        return $this->box($this->t('My password'), $this->form('admin/action',
            $field('current', $this->t('Current password'), 'current-password') . $field('new', $this->t('New password'), 'new-password')
            . $field('again', $this->t('New password again'), 'new-password')
            . "<small>{$this->t('At least 10 characters.')} {$this->t('Other devices signed in to this account will be signed out.')}</small><button>{$this->t('Change password')}</button>",
            ['do' => 'password'], 'stack'), 'narrow');
    }

    /** Carries out one staff action and returns the page to show next. */
    private function act(array $staff): string
    {
        $mod = $this->app->mod;
        $board = $this->input('board');
        $no = (int) $this->input('no');
        $days = (float) $this->input('days');
        $expires = $days > 0 ? time() + (int) (min($days, 36500) * 86400) : null;
        switch ($this->input('do')) {
            case 'password':
                $mod->changePassword($staff, (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['again'] ?? ''));
                // Keep this session; every other one no longer matches.
                session_regenerate_id(true);
                $_SESSION['auth'] = Mod::fingerprint($mod->staffById($staff['id']));
                $_SESSION['weak'] = false;
                return 'admin';
            case 'delete':
                $mod->delete($staff, $board, $no, false);
                return "$board/";
            case 'delete-file':
                $mod->delete($staff, $board, $no, true);
                return "admin/post/$board/$no";
            case 'block-file':
                $mod->blockFile($staff, $board, $no);
                return "$board/";
            case 'delete-poster':
                $mod->deleteByPoster($staff, $board, $no);
                return "$board/";
            case 'move':
                $to = $this->input('to');
                $new = $mod->move($staff, $board, $no, $to);
                return "$to/thread/$new";
            case 'ban':
                $scope = $this->input('scope') === 'all' ? null : $board;
                $mod->banPoster($staff, $board, $no, $scope, $this->input('reason'), $expires, $this->input('warning') !== '');
                return 'admin/bans';
            case 'ban-address':
                $mod->ban($staff, $this->input('ip'), $board ?: null, $this->input('reason'), $expires);
                return 'admin/bans';
            case 'ban-request':
                $mod->requestBan($staff, $board, $no, $this->input('reason'));
                return 'admin';
            case 'unban':
                $mod->unban($staff, (int) $this->input('id'));
                return 'admin/bans';
            case 'dismiss':
                $mod->dismiss($staff, $board, $no);
                return 'admin';
            case 'sticky':
            case 'closed':
                $mod->setThread($staff, $board, $no, $this->input('do'), $this->input('on') === '1');
                return "admin/post/$board/$no";
            case 'board-save':
                $this->demand($staff, 'manage');
                $settings = [];
                foreach (Boards::DEFAULTS as $key => $default) {
                    $settings[$key] = is_bool($default) ? isset($_POST[$key]) : ($_POST[$key] ?? $default);
                }
                // Sizes are entered in megabytes and stored in bytes.
                if (is_numeric($_POST['max_file_mb'] ?? null)) {
                    $settings['max_file'] = (int) round(min((float) $_POST['max_file_mb'], 100000) * 1048576);
                }
                $this->app->boards->save($this->input('id'), ['title' => $this->input('title'), 'category' => $this->input('category')], $settings);
                $mod->record($staff, 'save board', "/{$this->input('id')}/");
                return 'admin/boards';
            case 'board-remove':
                $this->demand($staff, 'manage');
                if ($this->input('confirm') !== $this->input('id')) {
                    throw new UserError(__('Type the board address to confirm removing it.'));
                }
                $this->app->boards->remove($this->input('id'));
                $mod->record($staff, 'remove board', "/{$this->input('id')}/");
                return 'admin/boards';
            case 'staff-save':
                $this->demand($staff, 'manage');
                $mod->saveStaff($this->input('username'), (string) ($_POST['password'] ?? ''), $this->input('role'), $this->input('boards'));
                $mod->record($staff, 'save staff', $this->input('username'));
                if (strcasecmp($this->input('username'), $staff['username']) === 0) {
                    $_SESSION['auth'] = Mod::fingerprint($mod->staffById($staff['id']));
                }
                return 'admin/staff';
            case 'staff-remove':
                $mod->removeStaff($staff, (int) $this->input('id'));
                return 'admin/staff';
            case 'text-save':
                $this->demand($staff, 'manage');
                $this->app->setSetting('site', mb_substr($this->input('site'), 0, 60) ?: 'Channel');
                foreach (['news', 'rules', 'faq'] as $key) {
                    $this->app->setSetting($key, mb_substr($this->input($key), 0, 20000));
                }
                $mod->record($staff, 'save site text', '');
                return 'admin/text';
            case 'settings-save':
                $this->demand($staff, 'manage');
                $header = $this->input('country_header');
                if (!preg_match('/^[A-Za-z0-9-]{0,60}$/', $header)) {
                    throw new UserError(__('A header name uses letters, digits and dashes only.'));
                }
                $language = $this->input('language');
                if (!isset(Lang::available()[$language])) {
                    throw new UserError(__('Unknown language.'));
                }
                $this->app->captcha->configure($this->input('captcha_provider'), $this->input('captcha_site_key'), $this->input('captcha_secret_key'));
                $this->app->setSetting('language', $language);
                $this->app->setSetting('country_header', $header);
                $mod->record($staff, 'save settings', 'verification: ' . $this->input('captcha_provider'));
                return 'admin/settings';
            case 'filter-add':
                $mod->addFilter($staff, $this->input('pattern'), $this->input('action'), $this->input('replacement'));
                return 'admin/filters';
            case 'filter-remove':
                $mod->removeFilter($staff, (int) $this->input('id'));
                return 'admin/filters';
        }
        throw new UserError(__('Unknown action.'));
    }

    private function reports(array $staff): string
    {
        $rows = [];
        foreach ($this->app->mod->reports($staff) as $report) {
            $post = $this->app->boards->post($report['board'], $report['no']);
            if (!$post) {
                continue;
            }
            $reasons = [];
            foreach (array_count_values($report['reasons']) as $reason => $count) {
                $reasons[] = $this->t($reason) . " &times;$count";
            }
            $rows[] = [
                "<a href=\"{$this->u("{$report['board']}/thread/{$post['thread']}")}#p{$report['no']}\">/{$report['board']}/{$report['no']}</a>",
                $this->e(mb_substr($post['comment'], 0, 120)),
                implode('<br>', $reasons),
                "[<a href=\"{$this->u("admin/post/{$report['board']}/{$report['no']}")}\">{$this->t('Act')}</a>] "
                . $this->action('dismiss', $this->t('Dismiss'), ['board' => $report['board'], 'no' => $report['no']]),
            ];
        }
        return $this->box($this->t('Reports'), $this->table([$this->t('Post'), $this->t('Comment'), $this->t('Reasons'), ''], $rows, $this->t('No reports waiting.')));
    }

    private function search(array $staff, bool $submitted): string
    {
        $criteria = [];
        foreach (['q', 'board', 'no', 'ip', 'hash'] as $key) {
            $criteria[$key] = $submitted ? $this->input($key) : '';
        }
        $page = max(1, (int) $this->input('page'));
        $boards = ['' => $this->t('All my boards')];
        foreach ($this->app->boards->all() as $board) {
            if ($this->app->mod->can($staff, 'delete', $board['id'])) {
                $boards[$board['id']] = "/{$board['id']}/";
            }
        }
        $field = fn (string $name, string $label) => "<label>$label <input name=\"$name\" value=\"{$this->e($criteria[$name])}\"></label>";
        $ip = $this->app->mod->can($staff, 'ip') ? $field('ip', $this->t('Address')) : '';
        $form = $this->form('admin/search',
            $field('q', $this->t('Text in comment, subject, name, tripcode or file name'))
            . "<label>{$this->t('Board')} <select name=\"board\">{$this->options($boards, $criteria['board'])}</select></label>"
            . $field('no', $this->t('Post number')) . $ip . $field('hash', $this->t('File hash'))
            . "<button>{$this->t('Search')}</button>", [], 'stack');
        $html = $this->box($this->t('Search posts'), $form, 'narrow');
        if (!$submitted) {
            return $html;
        }
        $result = $this->app->mod->search($staff, $criteria, $page);
        foreach ($result['posts'] as $post) {
            $board = $this->app->boards->require($post['board']);
            $thread = $this->app->db->one('SELECT * FROM threads WHERE board = ? AND no = ?', [$post['board'], $post['thread']]);
            $html .= "<div class=\"thread\"><b>/{$board['id']}/</b>" . $this->view->post($board, $post, $thread, true, false) . '</div>';
        }
        if (!$result['posts']) {
            $html .= "<p class=\"empty\">{$this->t('Nothing found.')}</p>";
        }
        $turn = fn (int $to, string $label) => $this->form('admin/search', "<button>$label</button>", $criteria + ['page' => $to]);
        return $html . '<div class="center">' . ($page > 1 ? $turn($page - 1, $this->t('Previous')) : '')
            . ($result['more'] ? $turn($page + 1, $this->t('Next')) : '') . '</div>';
    }

    private function post(array $staff, string $boardId, int $no): string
    {
        $mod = $this->app->mod;
        $this->demand($staff, 'delete', $boardId);
        $board = $this->app->boards->require($boardId);
        $post = $this->app->boards->post($boardId, $no) ?? throw new UserError(__('That post does not exist.'), 404);
        $thread = $this->app->db->one('SELECT * FROM threads WHERE board = ? AND no = ?', [$boardId, $post['thread']]);
        $ids = ['board' => $boardId, 'no' => $no];
        $html = $this->view->post($board, $post, $thread, true, false);
        $tools = $this->action('delete', $this->t('Delete post'), $ids);
        if ($post['ext'] !== '' && !$post['filedeleted']) {
            $tools .= $this->action('delete-file', $this->t('Delete file only'), $ids);
            if ($mod->can($staff, 'blockfile', $boardId)) {
                $tools .= $this->action('block-file', $this->t('Delete and block this file'), $ids);
            }
        }
        if ($mod->can($staff, 'ip', $boardId)) {
            $tools .= $this->action('delete-poster', $this->t('Delete all by this poster'), $ids);
            $tools .= "<p>{$this->t('Address')}: <code>" . ($post['ip'] !== '' ? $this->e($post['ip']) : $this->t('erased')) . '</code></p>';
            if ($post['ip'] !== '') {
                $tools .= $this->form('admin/search', "<button>{$this->t('Search this address')}</button>", ['ip' => $post['ip']]);
            }
        }
        if ($post['no'] === $post['thread'] && $mod->can($staff, 'thread', $boardId)) {
            $tools .= $this->action('sticky', $thread['sticky'] ? $this->t('Unsticky') : $this->t('Sticky'), $ids + ['on' => $thread['sticky'] ? '0' : '1']);
            $tools .= $this->action('closed', $thread['closed'] ? $this->t('Reopen') : $this->t('Close'), $ids + ['on' => $thread['closed'] ? '0' : '1']);
        }
        $html .= $this->box($this->t('Post No.{n}', ['n' => $no]), $tools);

        if ($post['no'] === $post['thread'] && $mod->can($staff, 'thread', $boardId)) {
            $targets = [];
            foreach ($this->app->boards->all() as $other) {
                if ($other['id'] !== $boardId && $mod->can($staff, 'thread', $other['id'])) {
                    $targets[$other['id']] = "/{$other['id']}/ - {$this->e($other['title'])}";
                }
            }
            if ($targets) {
                $html .= $this->box($this->t('Move thread'), $this->form('admin/action',
                    "<label>{$this->t('Move to')} <select name=\"to\">{$this->options($targets)}</select></label>"
                    . "<small>{$this->t('Posts get new numbers on the other board. Old links forward there.')}</small><button>{$this->t('Move thread')}</button>",
                    ['do' => 'move'] + $ids, 'stack'), 'narrow');
            }
        }
        if ($mod->can($staff, 'ban', $boardId)) {
            $scopes = ['board' => $this->t('/{board}/ only', ['board' => $boardId])];
            if ($staff['boards'] === '*') {
                $scopes['all'] = $this->t('All boards');
            }
            $html .= $this->box($this->t('Ban or warn'), $this->form('admin/action',
                "<label>{$this->t('Reason (the poster sees this)')} <textarea name=\"reason\" rows=\"3\" required></textarea></label>"
                . "<label>{$this->t('Days (0 means permanent)')} <input type=\"number\" name=\"days\" value=\"3\" min=\"0\" step=\"any\"></label>"
                . "<label>{$this->t('Where')} <select name=\"scope\">{$this->options($scopes)}</select></label>"
                . "<label class=\"check\"><input type=\"checkbox\" name=\"warning\" value=\"1\"> {$this->t('Warning only')}</label><button>{$this->t('Ban poster')}</button>",
                ['do' => 'ban'] + $ids, 'stack'), 'narrow');
        } elseif ($mod->can($staff, 'banrequest', $boardId)) {
            $html .= $this->box($this->t('Request a ban'), $this->form('admin/action',
                "<label>{$this->t('Why')} <input name=\"reason\" required></label><button>{$this->t('Send request')}</button>", ['do' => 'ban-request'] + $ids, 'stack'), 'narrow');
        }
        return $html;
    }

    private function bans(array $staff): string
    {
        $this->demand($staff, 'ban');
        $rows = [];
        foreach ($this->app->db->all('SELECT * FROM bans ORDER BY CASE WHEN appeal IS NULL THEN 1 ELSE 0 END, id DESC LIMIT 500') as $ban) {
            if (!$this->app->mod->can($staff, 'ban', $ban['board'])) {
                continue;
            }
            $expires = $ban['expires'] !== null ? date('Y-m-d H:i', $ban['expires'])
                : ($ban['warning'] ? ($ban['seen'] ? $this->t('Read') : $this->t('Unread')) : $this->t('Never'));
            $rows[] = [
                $this->e($ban['ip']), $ban['board'] === null ? $this->t('All') : "/{$this->e($ban['board'])}/",
                ($ban['warning'] ? "<b>{$this->t('Warning')}:</b> " : '') . $this->e($ban['reason']),
                $expires, $this->e($ban['staff']), $this->e($ban['appeal'] ?? ''),
                $this->action('unban', $this->t('Lift'), ['id' => $ban['id']]),
            ];
        }
        $add = $this->form('admin/action',
            "<label>{$this->t('Address or range')} <input name=\"ip\" required placeholder=\"203.0.113.7, 203.0.113.0/24\"></label>"
            . "<label>{$this->t('Board (empty means all)')} <input name=\"board\"></label><label>{$this->t('Reason')} <input name=\"reason\" required></label>"
            . "<label>{$this->t('Days (0 means permanent)')} <input type=\"number\" name=\"days\" value=\"3\" min=\"0\" step=\"any\"></label><button>{$this->t('Add ban')}</button>",
            ['do' => 'ban-address'], 'stack');
        $headings = [$this->t('Address'), $this->t('Board'), $this->t('Reason'), $this->t('Expires'), $this->t('By'), $this->t('Appeal'), ''];
        return $this->box($this->t('Bans and appeals'), $this->table($headings, $rows, $this->t('No bans.')))
            . $this->box($this->t('New ban'), $add, 'narrow');
    }

    private function boards(array $staff): string
    {
        $this->demand($staff, 'manage');
        $labels = [
            'description' => $this->t('Description'), 'default_name' => $this->t('Default name'), 'per_page' => $this->t('Threads per page'),
            'pages' => $this->t('Pages'), 'bump_limit' => $this->t('Bump limit (replies)'), 'image_limit' => $this->t('Image limit'),
            'max_comment' => $this->t('Comment length'), 'thread_cooldown' => $this->t('Seconds between new threads'),
            'reply_cooldown' => $this->t('Seconds between replies'), 'max_file' => $this->t('Largest file in megabytes'),
            'archive_days' => $this->t('Days kept in archive'), 'nsfw' => $this->t('Not safe for work'),
            'forced_anon' => $this->t('Everyone is anonymous'), 'poster_ids' => $this->t('Show poster IDs'), 'spoilers' => $this->t('Allow spoilers'),
            'video' => $this->t('Allow WebM and MP4 (needs FFmpeg)'), 'captcha' => $this->t('Require verification'), 'flags' => $this->t('Show country flags'),
            'math' => $this->t('Allow maths notation'), 'drawing' => $this->t('Allow Oekaki'),
        ];
        $form = function (array $board, bool $new) use ($labels): string {
            $fields = $new
                ? "<label>{$this->t('Address (like \"a\" or \"tech\")')} <input name=\"id\" pattern=\"[a-z0-9]{1,10}\" required></label>"
                : "<input type=\"hidden\" name=\"id\" value=\"{$board['id']}\">";
            $fields .= "<label>{$this->t('Title')} <input name=\"title\" value=\"{$this->e($board['title'])}\" required></label>"
                . "<label>{$this->t('Category')} <input name=\"category\" value=\"{$this->e($board['category'])}\"></label>";
            foreach (Boards::DEFAULTS as $key => $default) {
                $value = $board[$key];
                if ($key === 'max_file') {
                    $megabytes = rtrim(rtrim(number_format($value / 1048576, 3, '.', ''), '0'), '.');
                    $fields .= "<label>{$labels[$key]} <input name=\"max_file_mb\" value=\"$megabytes\" type=\"number\" min=\"0.1\" step=\"any\"></label>";
                    continue;
                }
                $fields .= is_bool($default)
                    ? "<label class=\"check\"><input type=\"checkbox\" name=\"$key\" value=\"1\"" . ($value ? ' checked' : '') . "> {$labels[$key]}</label>"
                    : "<label>{$labels[$key]} <input name=\"$key\" value=\"{$this->e($value)}\"" . (is_int($default) ? ' type="number" min="0"' : '') . '></label>';
            }
            return $this->form('admin/action', "$fields<button>" . ($new ? $this->t('Create board') : $this->t('Save')) . '</button>', ['do' => 'board-save'], 'stack');
        };
        $html = '';
        foreach ($this->app->boards->all() as $board) {
            $remove = $this->form('admin/action',
                '<label>' . $this->t('Type {board} to remove this board and everything on it', ['board' => "<b>{$board['id']}</b>"])
                . " <input name=\"confirm\" required></label><button data-confirm=\"{$this->t('This cannot be undone. Continue?')}\">{$this->t('Remove board')}</button>",
                ['do' => 'board-remove', 'id' => $board['id']], 'stack');
            $html .= "<details class=\"box narrow\"><summary>/{$board['id']}/ - {$this->e($board['title'])}</summary><div class=\"boxcontent\">{$form($board, false)}<hr>$remove</div></details>";
        }
        $blank = ['title' => '', 'category' => ''] + Boards::DEFAULTS;
        return $html . $this->box($this->t('New board'), $form($blank, true), 'narrow');
    }

    private function staffPage(array $staff): string
    {
        $this->demand($staff, 'manage');
        $roles = ['janitor' => $this->t('Janitor'), 'moderator' => $this->t('Moderator'), 'admin' => $this->t('Admin')];
        $rows = [];
        foreach ($this->app->db->all('SELECT * FROM staff ORDER BY username') as $account) {
            $rows[] = [$this->e($account['username']), $roles[$account['role']] ?? '', $this->e($account['boards']),
                $this->action('staff-remove', $this->t('Remove'), ['id' => $account['id']])];
        }
        $form = $this->form('admin/action',
            "<label>{$this->t('Username')} <input name=\"username\" required></label><label>{$this->t('Password (leave empty to keep)')} <input type=\"password\" name=\"password\" autocomplete=\"new-password\"></label>"
            . "<label>{$this->t('Role')} <select name=\"role\">{$this->options($roles)}</select></label>"
            . "<label>{$this->t('Boards (* or a list like a,tech)')} <input name=\"boards\" value=\"*\"></label><button>{$this->t('Save account')}</button>",
            ['do' => 'staff-save'], 'stack');
        return $this->box($this->t('Staff'), $this->table([$this->t('Username'), $this->t('Role'), $this->t('Boards'), ''], $rows, $this->t('No accounts.')))
            . $this->box($this->t('Add or change an account'), $form, 'narrow');
    }

    private function text(array $staff): string
    {
        $this->demand($staff, 'manage');
        $fields = "<label>{$this->t('Site name')} <input name=\"site\" value=\"{$this->e($this->app->setting('site', 'Channel'))}\"></label>";
        foreach (['news' => $this->t('News (front page and boards)'), 'rules' => $this->t('Rules'), 'faq' => $this->t('FAQ')] as $key => $label) {
            $fields .= "<label>$label <textarea name=\"$key\" rows=\"8\">{$this->e($this->app->setting($key))}</textarea></label>";
        }
        return $this->box($this->t('Site text'), $this->form('admin/action', "$fields<button>{$this->t('Save')}</button>", ['do' => 'text-save'], 'stack'), 'narrow');
    }

    private function settings(array $staff): string
    {
        $this->demand($staff, 'manage');
        $languages = array_map($this->e(...), Lang::available());
        $providers = [];
        $keys = [];
        foreach ($this->app->captcha->providers() as $id => $provider) {
            $providers[$id] = $this->e($provider['name']);
            if (isset($provider['keys']) && str_starts_with($provider['keys'], 'https://')) {
                $keys[] = "<a href=\"{$this->e($provider['keys'])}\" target=\"_blank\" rel=\"noopener noreferrer\">{$this->e($provider['name'])}</a>";
            }
        }
        $secret = $this->app->setting('captcha_secret_key') !== '' ? $this->t('Saved. Leave empty to keep it.') : '';
        $database = $this->app->geo->available()
            ? $this->t('A country database is installed.')
            : $this->t('No country database found. Put a .mmdb country file at data/geoip.mmdb.');
        $fields = "<label>{$this->t('Default language')} <select name=\"language\">{$this->options($languages, $this->app->setting('language', 'en'))}</select></label><hr>"
            . "<label>{$this->t('Verification service')} <select name=\"captcha_provider\">{$this->options($providers, $this->app->captcha->active()['id'])}</select></label>"
            . "<label>{$this->t('Site key')} <input name=\"captcha_site_key\" value=\"{$this->e($this->app->setting('captcha_site_key'))}\" autocomplete=\"off\"></label>"
            . "<label>{$this->t('Secret key')} <input type=\"password\" name=\"captcha_secret_key\" autocomplete=\"new-password\" placeholder=\"$secret\"></label>"
            . "<p><small>{$this->t('Get keys from:')} " . implode(', ', $keys) . ". {$this->t('Turn verification on or off for each board under Boards.')}</small></p><hr>"
            . "<p>$database</p><label>{$this->t('Country header set by your proxy (optional)')} <input name=\"country_header\" value=\"{$this->e($this->app->setting('country_header'))}\" placeholder=\"CF-IPCountry\">"
            . "<small>{$this->t('Only fill this in if every visitor comes through that proxy. Otherwise visitors could fake their country.')}</small></label>"
            . "<button>{$this->t('Save')}</button>";
        return $this->box($this->t('Settings'), $this->form('admin/action', $fields, ['do' => 'settings-save'], 'stack'), 'narrow');
    }

    private function filters(array $staff): string
    {
        $this->demand($staff, 'manage');
        $actions = ['replace' => $this->t('Replace'), 'reject' => $this->t('Reject the post'), 'ban' => $this->t('Ban the poster')];
        $rows = [];
        foreach ($this->app->db->all('SELECT * FROM filters ORDER BY id') as $filter) {
            $rows[] = [$this->e($filter['pattern']), $actions[$filter['action']] ?? '', $this->e($filter['replacement']),
                $this->action('filter-remove', $this->t('Remove'), ['id' => $filter['id']])];
        }
        $form = $this->form('admin/action',
            "<label>{$this->t('Phrase')} <input name=\"pattern\" required></label><label>{$this->t('Action')} <select name=\"action\">{$this->options($actions)}</select></label>"
            . "<label>{$this->t('Replacement')} <input name=\"replacement\"></label><button>{$this->t('Add filter')}</button>", ['do' => 'filter-add'], 'stack');
        return $this->box($this->t('Word filters'), $this->table([$this->t('Phrase'), $this->t('Action'), $this->t('Replacement'), ''], $rows, $this->t('No filters.')))
            . $this->box($this->t('New filter'), $form, 'narrow');
    }

    private function log(): string
    {
        $rows = array_map(fn ($entry) => [date('Y-m-d H:i:s', $entry['time']), $this->e($entry['staff']),
            $this->e($entry['action']), $this->e($entry['detail'])], $this->app->mod->log());
        return $this->box($this->t('Action log'), $this->table([$this->t('Time'), $this->t('Staff'), $this->t('Action'), $this->t('Detail')], $rows, $this->t('Nothing yet.')));
    }
}
