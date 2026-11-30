<?php
declare(strict_types=1);

/** Boards, threads, deletion, pruning and the archive. */
final class Boards
{
    public const DEFAULTS = [
        'description' => '', 'nsfw' => false, 'default_name' => 'Anonymous', 'forced_anon' => false,
        'poster_ids' => false, 'spoilers' => true, 'video' => false, 'captcha' => true,
        'per_page' => 15, 'pages' => 10, 'bump_limit' => 300, 'image_limit' => 150, 'max_comment' => 2000,
        'thread_cooldown' => 600, 'reply_cooldown' => 60, 'max_file' => 4194304, 'archive_days' => 3,
    ];

    private const RESERVED = ['admin', 'install', 'rules', 'faq', 'banned', 'post', 'delete', 'report', 'captcha', 'css', 'js', 'img', 'uploads'];

    private array $postCache = [];

    public function __construct(private App $app)
    {
    }

    public function save(string $id, array $info, array $settings = []): void
    {
        if (!preg_match('/^[a-z0-9]{1,10}$/', $id) || in_array($id, self::RESERVED, true)) {
            throw new UserError('Board addresses are 1 to 10 lowercase letters or digits and must not be a reserved word.');
        }
        $title = mb_substr(trim($info['title'] ?? ''), 0, 100);
        if ($title === '') {
            throw new UserError('A board needs a title.');
        }
        $category = mb_substr(trim($info['category'] ?? ''), 0, 100) ?: 'Other';
        $clean = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (array_key_exists($key, $settings)) {
                $value = $settings[$key];
                $clean[$key] = match (gettype($default)) {
                    'boolean' => (bool) $value,
                    'integer' => max(0, (int) $value),
                    default => mb_substr(trim((string) $value), 0, 200),
                };
            }
        }
        foreach (['per_page', 'pages', 'max_comment', 'max_file'] as $key) {
            if (isset($clean[$key])) {
                $clean[$key] = max(1, $clean[$key]);
            }
        }
        $json = json_encode($clean);
        if ($this->app->db->one('SELECT id FROM boards WHERE id = ?', [$id])) {
            $this->app->db->run('UPDATE boards SET title = ?, category = ?, settings = ? WHERE id = ?', [$title, $category, $json, $id]);
        } else {
            $this->app->db->run('INSERT INTO boards (id, title, category, settings) VALUES (?, ?, ?, ?)', [$id, $title, $category, $json]);
        }
    }

    private function hydrate(array $row): array
    {
        $settings = (json_decode($row['settings'], true) ?: []) + self::DEFAULTS;
        unset($row['settings']);
        return $row + $settings;
    }

    public function get(string $id): ?array
    {
        $row = $this->app->db->one('SELECT * FROM boards WHERE id = ?', [$id]);
        return $row ? $this->hydrate($row) : null;
    }

    public function require(string $id): array
    {
        return $this->get($id) ?? throw new UserError('That board does not exist.', 404);
    }

    public function all(): array
    {
        return array_map($this->hydrate(...), $this->app->db->all("SELECT * FROM boards ORDER BY CASE WHEN category = 'Other' THEN 1 ELSE 0 END, category, id"));
    }

    public function remove(string $id): void
    {
        foreach ($this->app->db->all('SELECT no FROM threads WHERE board = ?', [$id]) as $thread) {
            $this->deletePost($id, $thread['no'], false);
        }
        $this->app->db->run('DELETE FROM reports WHERE board = ?', [$id]);
        $this->app->db->run('DELETE FROM boards WHERE id = ?', [$id]);
    }

    public function post(string $board, int $no): ?array
    {
        return $this->app->db->one('SELECT * FROM posts WHERE board = ? AND no = ?', [$board, $no]);
    }

    public function thread(string $board, int $no): ?array
    {
        $thread = $this->app->db->one('SELECT * FROM threads WHERE board = ? AND no = ?', [$board, $no]);
        if (!$thread) {
            return null;
        }
        $thread['posts'] = $this->app->db->all('SELECT * FROM posts WHERE board = ? AND thread = ? ORDER BY no', [$board, $no]);
        return $thread;
    }

    /** Thread rows joined with their opening post. */
    private function listing(string $where, array $params, string $order, ?int $limit = null, int $offset = 0): array
    {
        $sql = "SELECT p.*, t.sticky, t.closed, t.archived_at, t.bumped, t.modified, t.replies, t.images
            FROM threads t JOIN posts p ON p.board = t.board AND p.no = t.no WHERE $where ORDER BY $order";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        }
        return $this->app->db->all($sql, $params);
    }

    public function catalog(string $board): array
    {
        return $this->listing('t.board = ? AND t.archived_at IS NULL', [$board], 't.sticky DESC, t.bumped DESC');
    }

    public function archive(string $board): array
    {
        return $this->listing('t.board = ? AND t.archived_at IS NOT NULL', [$board], 't.no DESC');
    }

    /** One page of a board: opening posts plus their latest replies. */
    public function index(array $board, int $page): array
    {
        $count = (int) $this->app->db->one('SELECT COUNT(*) AS c FROM threads WHERE board = ? AND archived_at IS NULL', [$board['id']])['c'];
        $pages = max(1, min($board['pages'], (int) ceil($count / $board['per_page'])));
        if ($page < 1 || $page > $pages) {
            throw new UserError('That page does not exist.', 404);
        }
        $threads = $this->listing('t.board = ? AND t.archived_at IS NULL', [$board['id']], 't.sticky DESC, t.bumped DESC',
            $board['per_page'], ($page - 1) * $board['per_page']);
        foreach ($threads as &$thread) {
            $limit = $thread['sticky'] ? 1 : 5;
            $replies = array_reverse($this->app->db->all(
                "SELECT * FROM posts WHERE board = ? AND thread = ? AND no <> thread ORDER BY no DESC LIMIT $limit",
                [$board['id'], $thread['no']]
            ));
            $thread['posts'] = array_merge([$thread], $replies);
            $shownImages = count(array_filter($replies, fn ($r) => $r['ext'] !== '' && !$r['filedeleted']));
            $thread['omitted_replies'] = $thread['replies'] - count($replies);
            $thread['omitted_images'] = max(0, $thread['images'] - $shownImages);
        }
        return ['threads' => $threads, 'page' => $page, 'pages' => $pages];
    }

    public function popular(int $limit = 8): array
    {
        $safe = array_column(array_filter($this->all(), fn ($b) => !$b['nsfw']), 'id');
        if (!$safe) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($safe), '?'));
        return $this->listing("t.board IN ($marks) AND t.archived_at IS NULL", $safe, 't.replies DESC, p.time DESC', $limit);
    }

    public function stats(): array
    {
        $db = $this->app->db;
        return [
            'posts' => (int) $db->one('SELECT COALESCE(SUM(next_no), 0) AS c FROM boards')['c'],
            'threads' => (int) $db->one('SELECT COUNT(*) AS c FROM threads WHERE archived_at IS NULL')['c'],
            'bytes' => (int) $db->one('SELECT COALESCE(SUM(fsize), 0) AS c FROM posts WHERE filedeleted = 0')['c'],
        ];
    }

    /** Address of a board or post for quote links, or null when it does not exist. */
    public function link(string $board, ?int $no): ?string
    {
        if ($no === null) {
            return $this->get($board) ? $this->app->url("$board/") : null;
        }
        $this->postCache["$board/$no"] ??= $this->post($board, $no)['thread'] ?? 0;
        $thread = $this->postCache["$board/$no"];
        return $thread ? $this->app->url("$board/thread/$thread") . "#p$no" : null;
    }

    public function filePath(string $board, array $post): string
    {
        return $this->app->config['uploads'] . "/$board/{$post['tim']}{$post['ext']}";
    }

    public function thumbPath(string $board, array $post): string
    {
        return $this->app->config['uploads'] . "/$board/{$post['tim']}s.jpg";
    }

    private function unlinkFiles(string $board, array $post): void
    {
        if ($post['tim'] === '') {
            return;
        }
        foreach ([$this->filePath($board, $post), $this->thumbPath($board, $post)] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function setFlag(string $board, int $no, string $flag, bool $on): void
    {
        if (!in_array($flag, ['sticky', 'closed'], true)) {
            throw new UserError('Unknown thread option.');
        }
        $this->app->db->run("UPDATE threads SET $flag = ?, modified = ? WHERE board = ? AND no = ?", [(int) $on, time(), $board, $no]);
    }

    /** Deletes a post (or only its file). Deleting an opening post deletes the whole thread. */
    public function deletePost(string $board, int $no, bool $fileOnly): void
    {
        $post = $this->post($board, $no) ?? throw new UserError('That post does not exist.', 404);
        $this->postCache = [];
        $db = $this->app->db;
        if ($fileOnly) {
            if ($post['ext'] === '' || $post['filedeleted']) {
                throw new UserError('That post has no file.');
            }
            $this->unlinkFiles($board, $post);
            $db->run('UPDATE posts SET filedeleted = 1 WHERE board = ? AND no = ?', [$board, $no]);
        } elseif ($post['thread'] === $no) {
            foreach ($db->all('SELECT * FROM posts WHERE board = ? AND thread = ?', [$board, $no]) as $reply) {
                $this->unlinkFiles($board, $reply);
                $db->run('DELETE FROM reports WHERE board = ? AND no = ?', [$board, $reply['no']]);
            }
            $db->run('DELETE FROM posts WHERE board = ? AND thread = ?', [$board, $no]);
            $db->run('DELETE FROM threads WHERE board = ? AND no = ?', [$board, $no]);
            return;
        } else {
            $this->unlinkFiles($board, $post);
            $db->run('DELETE FROM posts WHERE board = ? AND no = ?', [$board, $no]);
            $db->run('DELETE FROM reports WHERE board = ? AND no = ?', [$board, $no]);
        }
        $this->recount($board, $post['thread']);
    }

    public function recount(string $board, int $thread): void
    {
        $counts = $this->app->db->one(
            "SELECT COUNT(*) AS replies, COALESCE(SUM(CASE WHEN ext <> '' AND filedeleted = 0 THEN 1 ELSE 0 END), 0) AS images
             FROM posts WHERE board = ? AND thread = ? AND no <> thread",
            [$board, $thread]
        );
        $this->app->db->run('UPDATE threads SET replies = ?, images = ?, modified = ? WHERE board = ? AND no = ?',
            [(int) $counts['replies'], (int) $counts['images'], time(), $board, $thread]);
    }

    /** Moves threads that fell off the last page into the archive. Sticky threads stay. */
    public function prune(array $board): void
    {
        $capacity = $board['per_page'] * $board['pages'];
        $kept = 0;
        foreach ($this->catalog($board['id']) as $thread) {
            if ($thread['sticky'] || $kept < $capacity) {
                $kept++;
                continue;
            }
            $this->app->db->run('UPDATE threads SET archived_at = ?, closed = 1, modified = ? WHERE board = ? AND no = ?',
                [time(), time(), $board['id'], $thread['no']]);
        }
    }

    /** Scheduled work: expire the archive and old bans, and erase old addresses. */
    public function maintain(?int $now = null): void
    {
        $now ??= time();
        $db = $this->app->db;
        foreach ($this->all() as $board) {
            $expired = $db->all('SELECT no FROM threads WHERE board = ? AND archived_at <= ?',
                [$board['id'], $now - $board['archive_days'] * 86400]);
            foreach ($expired as $thread) {
                $this->deletePost($board['id'], $thread['no'], false);
            }
        }
        $cutoff = $now - $this->app->config['ip_days'] * 86400;
        $db->run("UPDATE posts SET ip = '' WHERE time < ? AND ip <> ''", [$cutoff]);
        $db->run('DELETE FROM reports WHERE time < ?', [$cutoff]);
        $db->run('DELETE FROM logins WHERE time < ?', [$now - 86400]);
        // Expired bans are kept for the same period so staff can review history.
        $db->run('DELETE FROM bans WHERE expires IS NOT NULL AND expires < ?', [$cutoff]);
    }
}
