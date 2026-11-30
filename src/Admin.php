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
            $_SESSION['token'] = bin2hex(random_bytes(24));
            $this->redirect('admin');
            return;
        }
        $staff = $this->view->staff;
        if ($staff === null) {
            if ($page !== '') {
                throw new UserError('Log in to use the staff area.', 403);
            }
            echo $this->view->layout('Staff login', $this->box('Staff login',
                "<form method=\"post\" action=\"{$this->u('admin/login')}\" class=\"stack\"><label>Username <input name=\"username\" required autocomplete=\"username\"></label>"
                . '<label>Password <input type="password" name="password" required autocomplete="current-password"></label><button>Log in</button></form>', 'narrow'), ['nav' => false]);
            return;
        }
        if ($posting) {
            if (!hash_equals($_SESSION['token'] ?? '', $this->input('token')) || $this->input('token') === '') {
                throw new UserError('Your session has changed. Go back, reload the page and try again.', 403);
            }
            if ($page === 'logout') {
                $_SESSION = [];
                session_destroy();
                $this->redirect('admin');
            } elseif ($page === 'action') {
                $this->redirect($this->act($staff));
            } else {
                throw new UserError('That page does not exist.', 404);
            }
            return;
        }
        $content = match (true) {
            $page === '' => $this->reports($staff),
            $page === 'bans' => $this->bans($staff),
            $page === 'boards' => $this->boards($staff),
            $page === 'staff' => $this->staffPage($staff),
            $page === 'text' => $this->text($staff),
            $page === 'filters' => $this->filters($staff),
            $page === 'log' => $this->log(),
            preg_match('~^post/([a-z0-9]+)/(\d{1,12})$~', $page, $m) === 1 => $this->post($staff, $m[1], (int) $m[2]),
            default => throw new UserError('That page does not exist.', 404),
        };
        $links = '';
        $menu = ['' => 'Reports'];
        if ($this->app->mod->can($staff, 'ban')) {
            $menu['bans'] = 'Bans';
        }
        if ($this->app->mod->can($staff, 'manage')) {
            $menu += ['boards' => 'Boards', 'staff' => 'Staff', 'text' => 'Site text', 'filters' => 'Filters'];
        }
        foreach ($menu + ['log' => 'Log'] as $path => $label) {
            $links .= "[<a href=\"{$this->u(rtrim("admin/$path", '/'))}\">$label</a>] ";
        }
        $bar = "<div class=\"adminBar\">$links {$this->form('admin/logout', '<button>Log out ' . $this->e($staff['username']) . '</button>')}</div><hr>";
        echo $this->view->layout('Manage', $bar . $content);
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
        return $this->form('admin/action', "<button>$label</button>", ['do' => $do] + $hidden);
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

    private function demandManage(array $staff): void
    {
        if (!$this->app->mod->can($staff, 'manage')) {
            throw new UserError('You do not have permission to do that.', 403);
        }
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
                $this->demandManage($staff);
                $settings = [];
                foreach (Boards::DEFAULTS as $key => $default) {
                    $settings[$key] = is_bool($default) ? isset($_POST[$key]) : ($_POST[$key] ?? $default);
                }
                $this->app->boards->save($this->input('id'), ['title' => $this->input('title'), 'category' => $this->input('category')], $settings);
                $mod->record($staff, 'save board', "/{$this->input('id')}/");
                return 'admin/boards';
            case 'board-remove':
                $this->demandManage($staff);
                if ($this->input('confirm') !== $this->input('id')) {
                    throw new UserError('Type the board address to confirm removing it.');
                }
                $this->app->boards->remove($this->input('id'));
                $mod->record($staff, 'remove board', "/{$this->input('id')}/");
                return 'admin/boards';
            case 'staff-save':
                $this->demandManage($staff);
                $mod->saveStaff($this->input('username'), (string) ($_POST['password'] ?? ''), $this->input('role'), $this->input('boards'));
                $mod->record($staff, 'save staff', $this->input('username'));
                return 'admin/staff';
            case 'staff-remove':
                $mod->removeStaff($staff, (int) $this->input('id'));
                return 'admin/staff';
            case 'text-save':
                $this->demandManage($staff);
                $this->app->setSetting('site', mb_substr($this->input('site'), 0, 60) ?: 'Channel');
                foreach (['news', 'rules', 'faq'] as $key) {
                    $this->app->setSetting($key, mb_substr($this->input($key), 0, 20000));
                }
                $mod->record($staff, 'save site text', '');
                return 'admin/text';
            case 'filter-add':
                $mod->addFilter($staff, $this->input('pattern'), $this->input('action'), $this->input('replacement'));
                return 'admin/filters';
            case 'filter-remove':
                $mod->removeFilter($staff, (int) $this->input('id'));
                return 'admin/filters';
        }
        throw new UserError('Unknown action.');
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
                $reasons[] = $this->e($reason) . " &times;$count";
            }
            $rows[] = [
                "<a href=\"{$this->u("{$report['board']}/thread/{$post['thread']}")}#p{$report['no']}\">/{$report['board']}/{$report['no']}</a>",
                $this->e(mb_substr($post['comment'], 0, 120)),
                implode('<br>', $reasons),
                "[<a href=\"{$this->u("admin/post/{$report['board']}/{$report['no']}")}\">Act</a>] "
                . $this->action('dismiss', 'Dismiss', ['board' => $report['board'], 'no' => $report['no']]),
            ];
        }
        return $this->box('Reports', $this->table(['Post', 'Comment', 'Reasons', ''], $rows, 'No reports waiting.'));
    }

    private function post(array $staff, string $boardId, int $no): string
    {
        $mod = $this->app->mod;
        if (!$mod->can($staff, 'delete', $boardId)) {
            throw new UserError('You do not have permission to do that.', 403);
        }
        $board = $this->app->boards->require($boardId);
        $post = $this->app->boards->post($boardId, $no) ?? throw new UserError('That post does not exist.', 404);
        $thread = $this->app->db->one('SELECT * FROM threads WHERE board = ? AND no = ?', [$boardId, $post['thread']]);
        $ids = ['board' => $boardId, 'no' => $no];
        $html = $this->view->post($board, $post, $thread, true, false);
        $tools = $this->action('delete', 'Delete post', $ids);
        if ($post['ext'] !== '' && !$post['filedeleted']) {
            $tools .= $this->action('delete-file', 'Delete file only', $ids);
            if ($mod->can($staff, 'blockfile', $boardId)) {
                $tools .= $this->action('block-file', 'Delete and block this file', $ids);
            }
        }
        if ($mod->can($staff, 'ip', $boardId)) {
            $tools .= $this->action('delete-poster', 'Delete all by this poster', $ids);
            $tools .= '<p>Address: <code>' . $this->e($post['ip'] ?: 'erased') . '</code></p>';
        }
        if ($post['no'] === $post['thread'] && $mod->can($staff, 'thread', $boardId)) {
            $tools .= $this->action('sticky', $thread['sticky'] ? 'Unsticky' : 'Sticky', $ids + ['on' => $thread['sticky'] ? '0' : '1']);
            $tools .= $this->action('closed', $thread['closed'] ? 'Reopen' : 'Close', $ids + ['on' => $thread['closed'] ? '0' : '1']);
        }
        $html .= $this->box("Post No.$no", $tools);
        if ($mod->can($staff, 'ban', $boardId)) {
            $all = $staff['boards'] === '*' ? '<option value="all">All boards</option>' : '';
            $html .= $this->box('Ban or warn', $this->form('admin/action',
                '<label>Reason (the poster sees this) <textarea name="reason" rows="3" required></textarea></label>'
                . '<label>Days (0 means permanent) <input type="number" name="days" value="3" min="0" step="any"></label>'
                . "<label>Where <select name=\"scope\"><option value=\"board\">/$boardId/ only</option>$all</select></label>"
                . '<label class="check"><input type="checkbox" name="warning" value="1"> Warning only</label><button>Ban poster</button>',
                ['do' => 'ban'] + $ids, 'stack'), 'narrow');
        } elseif ($mod->can($staff, 'banrequest', $boardId)) {
            $html .= $this->box('Request a ban', $this->form('admin/action',
                '<label>Why <input name="reason" required></label><button>Send request</button>', ['do' => 'ban-request'] + $ids, 'stack'), 'narrow');
        }
        return $html;
    }

    private function bans(array $staff): string
    {
        if (!$this->app->mod->can($staff, 'ban')) {
            throw new UserError('You do not have permission to do that.', 403);
        }
        $rows = [];
        foreach ($this->app->db->all('SELECT * FROM bans ORDER BY CASE WHEN appeal IS NULL THEN 1 ELSE 0 END, id DESC LIMIT 500') as $ban) {
            if (!$this->app->mod->can($staff, 'ban', $ban['board'])) {
                continue;
            }
            $rows[] = [
                $this->e($ban['ip']), $ban['board'] === null ? 'All' : "/{$this->e($ban['board'])}/",
                ($ban['warning'] ? '<b>Warning:</b> ' : '') . $this->e($ban['reason']),
                $ban['expires'] === null ? ($ban['warning'] ? ($ban['seen'] ? 'Read' : 'Unread') : 'Never') : date('Y-m-d H:i', $ban['expires']),
                $this->e($ban['staff']), $this->e($ban['appeal'] ?? ''),
                $this->action('unban', 'Lift', ['id' => $ban['id']]),
            ];
        }
        $add = $this->form('admin/action',
            '<label>Address or range <input name="ip" required placeholder="203.0.113.7 or 203.0.113.0/24"></label>'
            . '<label>Board (empty means all) <input name="board"></label><label>Reason <input name="reason" required></label>'
            . '<label>Days (0 means permanent) <input type="number" name="days" value="3" min="0" step="any"></label><button>Add ban</button>',
            ['do' => 'ban-address'], 'stack');
        return $this->box('Bans and appeals', $this->table(['Address', 'Board', 'Reason', 'Expires', 'By', 'Appeal', ''], $rows, 'No bans.'))
            . $this->box('New ban', $add, 'narrow');
    }

    private function boards(array $staff): string
    {
        $this->demandManage($staff);
        $labels = [
            'description' => 'Description', 'default_name' => 'Default name', 'per_page' => 'Threads per page', 'pages' => 'Pages',
            'bump_limit' => 'Bump limit (replies)', 'image_limit' => 'Image limit', 'max_comment' => 'Comment length',
            'thread_cooldown' => 'Seconds between new threads', 'reply_cooldown' => 'Seconds between replies',
            'max_file' => 'Largest file in bytes', 'archive_days' => 'Days kept in archive', 'nsfw' => 'Not safe for work',
            'forced_anon' => 'Everyone is anonymous', 'poster_ids' => 'Show poster IDs', 'spoilers' => 'Allow spoilers',
            'video' => 'Allow WebM and MP4 (needs FFmpeg)', 'captcha' => 'Require verification code',
        ];
        $form = function (array $board, bool $new) use ($labels): string {
            $fields = $new
                ? '<label>Address (like "a" or "tech") <input name="id" pattern="[a-z0-9]{1,10}" required></label>'
                : "<input type=\"hidden\" name=\"id\" value=\"{$board['id']}\">";
            $fields .= "<label>Title <input name=\"title\" value=\"{$this->e($board['title'])}\" required></label>"
                . "<label>Category <input name=\"category\" value=\"{$this->e($board['category'])}\"></label>";
            foreach (Boards::DEFAULTS as $key => $default) {
                $value = $board[$key];
                $fields .= is_bool($default)
                    ? "<label class=\"check\"><input type=\"checkbox\" name=\"$key\" value=\"1\"" . ($value ? ' checked' : '') . "> {$labels[$key]}</label>"
                    : "<label>{$labels[$key]} <input name=\"$key\" value=\"{$this->e($value)}\"" . (is_int($default) ? ' type="number" min="0"' : '') . '></label>';
            }
            return $this->form('admin/action', "$fields<button>" . ($new ? 'Create board' : 'Save') . '</button>', ['do' => 'board-save'], 'stack');
        };
        $html = '';
        foreach ($this->app->boards->all() as $board) {
            $remove = $this->form('admin/action',
                "<label>Type <b>{$board['id']}</b> to remove this board and everything on it <input name=\"confirm\" required></label><button>Remove board</button>",
                ['do' => 'board-remove', 'id' => $board['id']], 'stack');
            $html .= "<details class=\"box narrow\"><summary>/{$board['id']}/ - {$this->e($board['title'])}</summary><div class=\"boxcontent\">{$form($board, false)}<hr>$remove</div></details>";
        }
        $blank = ['title' => '', 'category' => ''] + Boards::DEFAULTS;
        return $html . $this->box('New board', $form($blank, true), 'narrow');
    }

    private function staffPage(array $staff): string
    {
        $this->demandManage($staff);
        $rows = [];
        foreach ($this->app->db->all('SELECT * FROM staff ORDER BY username') as $account) {
            $rows[] = [$this->e($account['username']), $this->e($account['role']), $this->e($account['boards']),
                $this->action('staff-remove', 'Remove', ['id' => $account['id']])];
        }
        $form = $this->form('admin/action',
            '<label>Username <input name="username" required></label><label>Password (leave empty to keep) <input type="password" name="password" autocomplete="new-password"></label>'
            . '<label>Role <select name="role"><option value="janitor">Janitor</option><option value="moderator">Moderator</option><option value="admin">Admin</option></select></label>'
            . '<label>Boards (* or a list like a,tech) <input name="boards" value="*"></label><button>Save account</button>',
            ['do' => 'staff-save'], 'stack');
        return $this->box('Staff', $this->table(['Username', 'Role', 'Boards', ''], $rows, 'No accounts.'))
            . $this->box('Add or change an account', $form, 'narrow');
    }

    private function text(array $staff): string
    {
        $this->demandManage($staff);
        $fields = "<label>Site name <input name=\"site\" value=\"{$this->e($this->app->setting('site', 'Channel'))}\"></label>";
        foreach (['news' => 'News (front page and boards)', 'rules' => 'Rules', 'faq' => 'FAQ'] as $key => $label) {
            $fields .= "<label>$label <textarea name=\"$key\" rows=\"8\">{$this->e($this->app->setting($key))}</textarea></label>";
        }
        return $this->box('Site text', $this->form('admin/action', "$fields<button>Save</button>", ['do' => 'text-save'], 'stack'), 'narrow');
    }

    private function filters(array $staff): string
    {
        $this->demandManage($staff);
        $rows = [];
        foreach ($this->app->db->all('SELECT * FROM filters ORDER BY id') as $filter) {
            $rows[] = [$this->e($filter['pattern']), $this->e($filter['action']), $this->e($filter['replacement']),
                $this->action('filter-remove', 'Remove', ['id' => $filter['id']])];
        }
        $form = $this->form('admin/action',
            '<label>Phrase <input name="pattern" required></label><label>Action <select name="action"><option value="replace">Replace</option><option value="reject">Reject the post</option><option value="ban">Ban the poster</option></select></label>'
            . '<label>Replacement <input name="replacement"></label><button>Add filter</button>', ['do' => 'filter-add'], 'stack');
        return $this->box('Word filters', $this->table(['Phrase', 'Action', 'Replacement', ''], $rows, 'No filters.'))
            . $this->box('New filter', $form, 'narrow');
    }

    private function log(): string
    {
        $rows = array_map(fn ($entry) => [date('Y-m-d H:i:s', $entry['time']), $this->e($entry['staff']),
            $this->e($entry['action']), $this->e($entry['detail'])], $this->app->mod->log());
        return $this->box('Action log', $this->table(['Time', 'Staff', 'Action', 'Detail'], $rows, 'Nothing yet.'));
    }
}
