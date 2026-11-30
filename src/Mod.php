<?php
declare(strict_types=1);

/** Raised when a ban or unread warning stops a post. */
class Banned extends UserError
{
}

/** Staff accounts, permissions, bans, reports, filters and the action log. */
final class Mod
{
    private const POWERS = [
        'janitor' => ['delete', 'reports', 'banrequest'],
        'moderator' => ['delete', 'reports', 'banrequest', 'ban', 'thread', 'ip', 'blockfile'],
        'admin' => ['delete', 'reports', 'banrequest', 'ban', 'thread', 'ip', 'blockfile', 'manage'],
    ];

    public const REASONS = ['Breaks a rule', 'Illegal content', 'Spam', 'Personal information', 'Wrong board'];

    public function __construct(private App $app)
    {
    }

    public static function role(string $role): string
    {
        return $role === 'mod' ? 'moderator' : $role;
    }

    public function can(?array $staff, string $power, ?string $board = null): bool
    {
        if ($staff === null || !in_array($power, self::POWERS[$staff['role']] ?? [], true)) {
            return false;
        }
        return $board === null || $staff['boards'] === '*' || in_array($board, explode(',', $staff['boards']), true);
    }

    private function demand(?array $staff, string $power, ?string $board = null): void
    {
        if (!$this->can($staff, $power, $board)) {
            throw new UserError(__('You do not have permission to do that.'), 403);
        }
    }

    public function record(array $staff, string $action, string $detail): void
    {
        $this->app->db->run('INSERT INTO modlog (time, staff, action, detail) VALUES (?, ?, ?, ?)',
            [time(), $staff['username'], $action, $detail]);
    }

    public function log(int $limit = 200): array
    {
        return $this->app->db->all("SELECT * FROM modlog ORDER BY id DESC LIMIT $limit");
    }

    // Accounts

    public function saveStaff(string $username, string $password, string $role, string $boards): void
    {
        $role = self::role($role);
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $username)) {
            throw new UserError(__('Usernames use letters, digits, dashes and underscores.'));
        }
        if (!isset(self::POWERS[$role])) {
            throw new UserError(__('Unknown role.'));
        }
        $boards = $boards === '' ? '*' : preg_replace('/[^a-z0-9,*]/', '', strtolower($boards));
        $db = $this->app->db;
        $existing = $db->one('SELECT * FROM staff WHERE username = ?', [$username]);
        if (($password !== '' || !$existing) && strlen($password) < 10) {
            throw new UserError(__('Password must be at least 10 characters.'));
        }
        if ($existing && $existing['role'] === 'admin' && $role !== 'admin' && $this->adminCount() === 1) {
            throw new UserError(__('There must be at least one admin.'));
        }
        $hash = $password === '' ? $existing['passhash'] : password_hash($password, PASSWORD_DEFAULT);
        if ($existing) {
            $db->run('UPDATE staff SET passhash = ?, role = ?, boards = ? WHERE id = ?', [$hash, $role, $boards, $existing['id']]);
        } else {
            $db->run('INSERT INTO staff (username, passhash, role, boards) VALUES (?, ?, ?, ?)', [$username, $hash, $role, $boards]);
        }
    }

    /** Stored in the session, so that changing a password signs out every other session. */
    public static function fingerprint(array $staff): string
    {
        return hash('sha256', $staff['passhash']);
    }

    public function changePassword(array $staff, string $current, string $new, string $again): void
    {
        $account = $this->staffById($staff['id']) ?? throw new UserError(__('No such account.'), 404);
        if (!password_verify($current, $account['passhash'])) {
            throw new UserError(__('Your current password is wrong.'), 403);
        }
        if ($new !== $again) {
            throw new UserError(__('The two new passwords do not match.'));
        }
        if (strlen($new) < 10) {
            throw new UserError(__('Password must be at least 10 characters.'));
        }
        $this->app->db->run('UPDATE staff SET passhash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $account['id']]);
        $this->record($account, 'change own password', '');
    }

    /** First steps for a new owner. @return array<string, bool> step => done */
    public function todo(): array
    {
        return [
            'site' => $this->app->setting('site', 'Channel') !== 'Channel',
            'rules' => trim($this->app->setting('rules')) !== '',
            'staff' => (int) $this->app->db->one('SELECT COUNT(*) AS c FROM staff')['c'] > 1,
        ];
    }

    private function adminCount(): int
    {
        return (int) $this->app->db->one("SELECT COUNT(*) AS c FROM staff WHERE role = 'admin'")['c'];
    }

    public function removeStaff(array $actor, int $id): void
    {
        $this->demand($actor, 'manage');
        $target = $this->staffById($id) ?? throw new UserError(__('No such account.'), 404);
        if ($target['role'] === 'admin' && $this->adminCount() === 1) {
            throw new UserError(__('There must be at least one admin.'));
        }
        $this->app->db->run('DELETE FROM staff WHERE id = ?', [$id]);
        $this->record($actor, 'remove staff', $target['username']);
    }

    public function staffById(int $id): ?array
    {
        return $this->app->db->one('SELECT * FROM staff WHERE id = ?', [$id]);
    }

    public function login(string $username, string $password, string $ip): array
    {
        $db = $this->app->db;
        $recent = (int) $db->one('SELECT COUNT(*) AS c FROM logins WHERE ip = ? AND time > ?', [$ip, time() - 900])['c'];
        if ($recent >= 5) {
            throw new UserError(__('Too many failed attempts. Try again in 15 minutes.'), 429);
        }
        $staff = $db->one('SELECT * FROM staff WHERE username = ?', [$username]);
        // Verify against a dummy hash for unknown names so timing does not reveal which names exist.
        $hash = $staff['passhash'] ?? '$2y$10$usesomesillystringforeuQ3l2cQm0c2eVgq0yq1Gm5cQ8yJ9n2';
        if (!password_verify($password, $hash) || !$staff) {
            $db->run('INSERT INTO logins (ip, time) VALUES (?, ?)', [$ip, time()]);
            throw new UserError(__('Wrong username or password.'), 403);
        }
        return $staff;
    }

    // Bans

    /** @return array{0: string, 1: int} packed address and prefix length */
    private static function parseRange(string $range): array
    {
        [$address, $bits] = array_pad(explode('/', trim($range), 2), 2, null);
        $packed = filter_var($address, FILTER_VALIDATE_IP) ? inet_pton($address) : false;
        if ($packed === false || ($bits !== null && (!ctype_digit($bits) || (int) $bits > strlen($packed) * 8))) {
            throw new UserError(__('That is not a valid address or range.'));
        }
        return [$packed, $bits === null ? strlen($packed) * 8 : (int) $bits];
    }

    private static function covers(string $range, string $ip): bool
    {
        [$network, $bits] = self::parseRange($range);
        $packed = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if ($packed === false || strlen($packed) !== strlen($network)) {
            return false;
        }
        $bytes = intdiv($bits, 8);
        if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        return $rest === 0 || (ord($packed[$bytes]) >> (8 - $rest)) === (ord($network[$bytes]) >> (8 - $rest));
    }

    private function insertBan(string $by, string $range, ?string $board, string $reason, ?int $expires, bool $warning): void
    {
        $this->app->db->run('INSERT INTO bans (ip, board, reason, created, expires, staff, warning) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [trim($range), $board ?: null, mb_substr($reason, 0, 1000), time(), $expires, $by, (int) $warning]);
    }

    public function ban(array $staff, string $range, ?string $board, string $reason, ?int $expires, bool $warning = false): void
    {
        $this->demand($staff, 'ban', $board ?: null);
        if (!$board && $staff['boards'] !== '*') {
            throw new UserError(__('You do not have permission to ban on all boards.'), 403);
        }
        [$packed, $bits] = self::parseRange($range);
        if ($bits < (strlen($packed) === 4 ? 8 : 16)) {
            throw new UserError(__('That range is too wide.'));
        }
        $this->insertBan($staff['username'], $range, $board, $reason, $expires, $warning);
        $this->record($staff, $warning ? 'warn' : 'ban', ($board ? "/$board/ " : 'all boards ') . $reason);
    }

    /** Bans the author of a post without showing the address to the caller. */
    public function banPoster(array $staff, string $board, int $no, ?string $scope, string $reason, ?int $expires, bool $warning): void
    {
        $post = $this->app->boards->post($board, $no) ?? throw new UserError(__('That post does not exist.'), 404);
        if ($post['ip'] === '') {
            throw new UserError(__('The address for that post has already been erased.'));
        }
        $this->demand($staff, 'ban', $board);
        $this->ban($staff, $post['ip'], $scope, $reason, $expires, $warning);
    }

    public function activeBans(string $ip): array
    {
        $rows = $this->app->db->all('SELECT * FROM bans WHERE (expires IS NULL OR expires > ?) AND (warning = 0 OR seen = 0) ORDER BY warning, id DESC', [time()]);
        return array_values(array_filter($rows, fn ($ban) => self::covers($ban['ip'], $ip)));
    }

    public function activeBan(string $ip, ?string $board): ?array
    {
        foreach ($this->activeBans($ip) as $ban) {
            if ($ban['board'] === null || $ban['board'] === $board) {
                return $ban;
            }
        }
        return null;
    }

    public function enforceBan(string $ip, string $board): void
    {
        $ban = $this->activeBan($ip, $board);
        if ($ban !== null) {
            throw new Banned($ban['warning'] ? __('You have been warned. Read the warning before posting again.') : __('You are banned from posting.'), 403);
        }
    }

    public function acknowledge(string $ip): void
    {
        foreach ($this->activeBans($ip) as $ban) {
            if ($ban['warning']) {
                $this->app->db->run('UPDATE bans SET seen = 1 WHERE id = ?', [$ban['id']]);
            }
        }
    }

    public function appeal(int $id, string $ip, string $text): void
    {
        foreach ($this->activeBans($ip) as $ban) {
            if ($ban['id'] === $id && !$ban['warning'] && $ban['appeal'] === null && trim($text) !== '') {
                $this->app->db->run('UPDATE bans SET appeal = ? WHERE id = ?', [mb_substr(trim($text), 0, 1000), $id]);
                return;
            }
        }
        throw new UserError(__('That ban cannot be appealed.'));
    }

    public function unban(array $staff, int $id): void
    {
        $ban = $this->app->db->one('SELECT * FROM bans WHERE id = ?', [$id]) ?? throw new UserError(__('No such ban.'), 404);
        $this->demand($staff, 'ban', $ban['board']);
        if ($ban['board'] === null && $staff['boards'] !== '*') {
            throw new UserError(__('You do not have permission to lift that ban.'), 403);
        }
        $this->app->db->run('DELETE FROM bans WHERE id = ?', [$id]);
        $this->record($staff, 'unban', "ban #$id");
    }

    // Reports and post actions

    public function report(string $board, int $no, string $reason, string $ip): void
    {
        $this->app->boards->post($board, $no) ?? throw new UserError(__('That post does not exist.'), 404);
        $this->app->mod->enforceBan($ip, $board);
        if (!in_array($reason, self::REASONS, true)) {
            throw new UserError(__('Choose a reason for the report.'));
        }
        $db = $this->app->db;
        $recent = (int) $db->one('SELECT COUNT(*) AS c FROM reports WHERE ip = ? AND time > ?', [$ip, time() - 600])['c'];
        if ($recent >= 10) {
            throw new UserError(__('You are reporting too quickly. Try again later.'), 429);
        }
        if (!$db->one("SELECT id FROM reports WHERE board = ? AND no = ? AND ip = ? AND staff = ''", [$board, $no, $ip])) {
            $db->run("INSERT INTO reports (board, no, reason, ip, staff, time) VALUES (?, ?, ?, ?, '', ?)", [$board, $no, $reason, $ip, time()]);
        }
    }

    public function requestBan(array $staff, string $board, int $no, string $reason): void
    {
        $this->demand($staff, 'banrequest', $board);
        $this->app->boards->post($board, $no) ?? throw new UserError(__('That post does not exist.'), 404);
        $this->app->db->run("INSERT INTO reports (board, no, reason, ip, staff, time) VALUES (?, ?, ?, '', ?, ?)",
            [$board, $no, mb_substr('Ban request: ' . $reason, 0, 200), $staff['username'], time()]);
    }

    /** Reported posts the staff member may act on, most reported first. */
    public function reports(array $staff): array
    {
        $this->demand($staff, 'reports');
        $queue = [];
        foreach ($this->app->db->all('SELECT * FROM reports ORDER BY id') as $report) {
            if (!$this->can($staff, 'reports', $report['board'])) {
                continue;
            }
            $key = "{$report['board']}/{$report['no']}";
            $queue[$key] ??= ['board' => $report['board'], 'no' => $report['no'], 'count' => 0, 'reasons' => []];
            $queue[$key]['count']++;
            $queue[$key]['reasons'][] = $report['reason'] . ($report['staff'] !== '' ? " ({$report['staff']})" : '');
        }
        usort($queue, fn ($a, $b) => $b['count'] <=> $a['count']);
        return $queue;
    }

    public function dismiss(array $staff, string $board, int $no): void
    {
        $this->demand($staff, 'reports', $board);
        $this->app->db->run('DELETE FROM reports WHERE board = ? AND no = ?', [$board, $no]);
        $this->record($staff, 'dismiss report', "/$board/$no");
    }

    public function delete(array $staff, string $board, int $no, bool $fileOnly): void
    {
        $this->demand($staff, 'delete', $board);
        $this->app->boards->deletePost($board, $no, $fileOnly);
        $this->record($staff, $fileOnly ? 'delete file' : 'delete post', "/$board/$no");
    }

    public function deleteByPoster(array $staff, string $board, int $no): void
    {
        $this->demand($staff, 'ip', $board);
        $ip = $this->app->boards->post($board, $no)['ip'] ?? '';
        if ($ip === '') {
            throw new UserError(__('The poster of that post cannot be identified.'));
        }
        foreach ($this->app->db->all('SELECT board, no FROM posts WHERE ip = ?', [$ip]) as $post) {
            // A post may already be gone because its thread was deleted.
            if ($this->can($staff, 'delete', $post['board']) && $this->app->boards->post($post['board'], $post['no'])) {
                $this->app->boards->deletePost($post['board'], $post['no'], false);
            }
        }
        $this->record($staff, 'delete by poster', "/$board/$no");
    }

    public function blockFile(array $staff, string $board, int $no): void
    {
        $this->demand($staff, 'blockfile', $board);
        $post = $this->app->boards->post($board, $no);
        if (!$post || $post['filehash'] === '') {
            throw new UserError(__('That post has no file.'));
        }
        if (!$this->app->db->one('SELECT filehash FROM banned_hashes WHERE filehash = ?', [$post['filehash']])) {
            $this->app->db->run('INSERT INTO banned_hashes (filehash, added) VALUES (?, ?)', [$post['filehash'], time()]);
        }
        $this->app->boards->deletePost($board, $no, false);
        $this->record($staff, 'delete and block file', "/$board/$no {$post['filehash']}");
    }

    public function setThread(array $staff, string $board, int $no, string $flag, bool $on): void
    {
        $this->demand($staff, 'thread', $board);
        $this->app->boards->setFlag($board, $no, $flag, $on);
        $this->record($staff, ($on ? '' : 'un') . $flag, "/$board/$no");
    }

    public function move(array $staff, string $board, int $no, string $to): int
    {
        $this->demand($staff, 'thread', $board);
        $this->demand($staff, 'thread', $to);
        $new = $this->app->boards->move($board, $no, $to);
        $this->record($staff, 'move thread', "/$board/$no to /$to/$new");
        return $new;
    }

    // Search

    private const PAGE = 50;

    /**
     * Finds posts on the boards the staff member looks after.
     * @param array $criteria q (text), board, no, ip, hash
     * @return array{posts: array, more: bool}
     */
    public function search(array $staff, array $criteria, int $page = 1): array
    {
        $get = fn (string $key): string => is_string($criteria[$key] ?? null) ? trim($criteria[$key]) : '';
        [$q, $board, $no, $ip, $hash] = [$get('q'), $get('board'), $get('no'), $get('ip'), $get('hash')];
        if ($q === '' && $no === '' && $ip === '' && $hash === '') {
            throw new UserError(__('Enter something to search for.'));
        }
        // Searching by address reveals it, so that needs the address power.
        $power = $ip === '' ? 'delete' : 'ip';
        $boards = [];
        foreach ($this->app->boards->all() as $row) {
            if (($board === '' || $board === $row['id']) && $this->can($staff, $power, $row['id'])) {
                $boards[] = $row['id'];
            }
        }
        if (!$boards) {
            throw new UserError(__('You do not have permission to do that.'), 403);
        }
        $where = ['board IN (' . implode(', ', array_fill(0, count($boards), '?')) . ')'];
        $params = $boards;
        if ($q !== '') {
            $columns = ['comment', 'subject', 'name', 'trip', 'filename'];
            $where[] = '(' . implode(' OR ', array_map(fn ($c) => "$c LIKE ? ESCAPE '!'", $columns)) . ')';
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
            array_push($params, ...array_fill(0, count($columns), $like));
        }
        foreach (['no' => $no, 'ip' => $ip, 'filehash' => $hash] as $column => $value) {
            if ($value !== '') {
                $where[] = "$column = ?";
                $params[] = $column === 'no' ? (int) $value : $value;
            }
        }
        $limit = self::PAGE + 1;
        $offset = (max(1, min($page, 10000)) - 1) * self::PAGE;
        $posts = $this->app->db->all('SELECT * FROM posts WHERE ' . implode(' AND ', $where)
            . " ORDER BY time DESC, board, no DESC LIMIT $limit OFFSET $offset", $params);
        return ['posts' => array_slice($posts, 0, self::PAGE), 'more' => count($posts) > self::PAGE];
    }

    // Word filters

    public function addFilter(array $staff, string $pattern, string $action, string $replacement): void
    {
        $this->demand($staff, 'manage');
        if (trim($pattern) === '' || !in_array($action, ['replace', 'reject', 'ban'], true)) {
            throw new UserError(__('A filter needs a phrase and an action.'));
        }
        $this->app->db->run('INSERT INTO filters (pattern, action, replacement) VALUES (?, ?, ?)',
            [mb_substr($pattern, 0, 200), $action, mb_substr($replacement, 0, 200)]);
        $this->record($staff, 'add filter', "$action: $pattern");
    }

    public function removeFilter(array $staff, int $id): void
    {
        $this->demand($staff, 'manage');
        $this->app->db->run('DELETE FROM filters WHERE id = ?', [$id]);
        $this->record($staff, 'remove filter', "filter #$id");
    }

    public function applyFilters(string $text, string $ip, ?array $staff): string
    {
        if ($this->can($staff, 'manage')) {
            return $text;
        }
        foreach ($this->app->db->all('SELECT * FROM filters ORDER BY id') as $filter) {
            $regex = '/' . preg_quote($filter['pattern'], '/') . '/iu';
            if (!preg_match($regex, $text)) {
                continue;
            }
            if ($filter['action'] === 'replace') {
                $text = preg_replace_callback($regex, fn () => $filter['replacement'], $text);
            } elseif ($filter['action'] === 'reject') {
                throw new UserError(__('Your post was blocked by a filter.'), 403);
            } else {
                $this->insertBan('filter', $ip, null, 'Posted blocked content.', null, false);
                throw new Banned(__('You are banned from posting.'), 403);
            }
        }
        return $text;
    }
}
