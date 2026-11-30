<?php
declare(strict_types=1);

/** Validates and stores new posts, and handles visitors deleting their own. */
final class Posting
{
    private const MAX_LINES = 100;

    public function __construct(private App $app)
    {
    }

    /**
     * @param array $input name, options, subject, comment, password, spoiler, capcode
     * @param ?array $file ['path' => temporary file, 'name' => original name]
     * @return array{0: int, 1: int} thread number and post number
     */
    public function create(string $boardId, ?int $thread, array $input, ?array $file, string $ip, ?array $staff, string $country = ''): array
    {
        $board = $this->app->boards->require($boardId);
        $isStaff = $this->app->mod->can($staff, 'delete', $boardId);
        $this->app->mod->enforceBan($ip, $boardId);
        $db = $this->app->db;

        $row = null;
        if ($thread !== null) {
            $row = $db->one('SELECT * FROM threads WHERE board = ? AND no = ?', [$boardId, $thread])
                ?? throw new UserError(__('That thread does not exist.'), 404);
            if ($row['archived_at'] !== null) {
                throw new UserError(__('This thread is archived.'), 403);
            }
            if ($row['closed'] && !$isStaff) {
                throw new UserError(__('This thread is closed.'), 403);
            }
        }

        $field = fn (string $key): string => is_string($input[$key] ?? null) && mb_check_encoding($input[$key], 'UTF-8') ? $input[$key] : '';
        $line = fn (string $key): string => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $field($key))), 0, 100);

        $comment = str_replace(["\r\n", "\r"], "\n", $field('comment'));
        $comment = trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $comment), "\n");
        if (trim($comment) === '') {
            $comment = '';
        }
        if (mb_strlen($comment) > $board['max_comment']) {
            throw new UserError(__('Comment is too long. The limit is {n} characters.', ['n' => $board['max_comment']]));
        }
        if (substr_count($comment, "\n") >= self::MAX_LINES) {
            throw new UserError(__('Comment has too many lines.'));
        }
        if ($thread === null && $file === null) {
            throw new UserError(__('A new thread needs a file.'));
        }
        if ($comment === '' && $file === null) {
            throw new UserError(__('A reply needs a comment or a file.'));
        }

        [$name, $trip] = $board['forced_anon'] ? ['', ''] : Trip::parse($line('name'), $this->app->config['secret']);
        $subject = $line('subject');
        $comment = $this->app->mod->applyFilters($comment, $ip, $staff);
        $name = $this->app->mod->applyFilters($name, $ip, $staff);
        $subject = $this->app->mod->applyFilters($subject, $ip, $staff);
        $name = $name !== '' ? $name : $board['default_name'];

        if (!$isStaff) {
            $this->checkCooldown($board, $thread, $ip);
        }
        $capcode = $isStaff && !empty($input['capcode']) ? $staff['role'] : '';

        $media = null;
        if ($file !== null) {
            $media = $this->app->media->inspect($file['path'], $file['name'], $board);
            if ($db->one('SELECT filehash FROM banned_hashes WHERE filehash = ?', [$media['hash']])) {
                throw new UserError(__('That file is not allowed here.'), 403);
            }
            if ($row !== null) {
                if ($row['images'] >= $board['image_limit']) {
                    throw new UserError(__('This thread has reached the image limit.'));
                }
                if ($db->one('SELECT no FROM posts WHERE board = ? AND thread = ? AND filehash = ? AND filedeleted = 0', [$boardId, $thread, $media['hash']])) {
                    throw new UserError(__('Duplicate file: it has already been posted in this thread.'));
                }
            }
        }

        // The country comes from the server (a trusted proxy header or the database), never from the form.
        $country = $board['flags'] ? (Geo::code($country) ?: $this->app->geo->lookup($ip)) : '';

        $password = $field('password');
        $delpass = $password === '' ? '' : password_hash($password, PASSWORD_DEFAULT);
        $sage = in_array('sage', preg_split('/\s+/', strtolower($line('options'))), true);

        $stored = ['tim' => '', 'ext' => '', 'filename' => '', 'fsize' => 0, 'w' => 0, 'h' => 0, 'tn_w' => 0, 'tn_h' => 0, 'filehash' => '', 'spoiler' => 0];
        if ($media !== null) {
            $stored['tim'] = (string) (int) (microtime(true) * 1000) . random_int(100, 999);
            $saved = $this->app->media->save($file['path'], $media, $this->app->config['uploads'] . "/$boardId", $stored['tim'], $thread === null ? 250 : 125);
            $stored = array_merge($stored, [
                'ext' => $media['ext'], 'filename' => $media['filename'], 'w' => $media['w'], 'h' => $media['h'],
                'filehash' => $media['hash'], 'spoiler' => (int) ($board['spoilers'] && !empty($input['spoiler'])),
            ], $saved);
        }

        try {
            $result = $db->transaction(function () use ($db, $board, $boardId, $thread, $row, $name, $trip, $capcode, $subject, $comment, $ip, $delpass, $stored, $sage, $country) {
                $db->run('UPDATE boards SET next_no = next_no + 1 WHERE id = ?', [$boardId]);
                $no = (int) $db->one('SELECT next_no FROM boards WHERE id = ?', [$boardId])['next_no'];
                $opening = $thread ?? $no;
                $posterId = $board['poster_ids']
                    ? substr(strtr(base64_encode(hash_hmac('sha256', "$ip|$boardId|$opening", $this->app->config['secret'], true)), '+/', '.-'), 0, 8)
                    : '';
                $values = [
                    'board' => $boardId, 'no' => $no, 'thread' => $opening, 'name' => $name, 'trip' => $trip, 'capcode' => $capcode,
                    'subject' => $subject, 'comment' => $comment, 'time' => time(), 'ip' => $ip, 'delpass' => $delpass,
                    'poster_id' => $posterId, 'filedeleted' => 0, 'country' => $country,
                ] + $stored;
                $columns = implode(', ', array_keys($values));
                $marks = implode(', ', array_fill(0, count($values), '?'));
                $db->run("INSERT INTO posts ($columns) VALUES ($marks)", array_values($values));
                if ($thread === null) {
                    $db->run('INSERT INTO threads (board, no, bumped, modified) VALUES (?, ?, ?, ?)', [$boardId, $no, $no, time()]);
                } else {
                    if (!$sage && $row['replies'] < $board['bump_limit']) {
                        $db->run('UPDATE threads SET bumped = ? WHERE board = ? AND no = ?', [$no, $boardId, $thread]);
                    }
                    $this->app->boards->recount($boardId, $thread);
                }
                return [$opening, $no];
            });
        } catch (Throwable $e) {
            foreach (glob($this->app->config['uploads'] . "/$boardId/{$stored['tim']}*") ?: [] as $orphan) {
                if ($stored['tim'] !== '') {
                    unlink($orphan);
                }
            }
            throw $e;
        }

        if ($thread === null) {
            $this->app->boards->prune($board);
        }
        return $result;
    }

    private function checkCooldown(array $board, ?int $thread, string $ip): void
    {
        $opening = $thread === null;
        $wait = $opening ? $board['thread_cooldown'] : $board['reply_cooldown'];
        $compare = $opening ? '=' : '<>';
        $last = $this->app->db->one("SELECT MAX(time) AS t FROM posts WHERE board = ? AND ip = ? AND no $compare thread", [$board['id'], $ip])['t'];
        if ($last !== null && ($left = (int) $last + $wait - time()) > 0) {
            throw new UserError(__('Please wait {n} more seconds before posting again.', ['n' => $left]), 429);
        }
    }

    public function deleteOwn(string $board, int $no, string $password, bool $fileOnly): void
    {
        $post = $this->app->boards->post($board, $no) ?? throw new UserError(__('That post does not exist.'), 404);
        if ($password === '' || $post['delpass'] === '' || !password_verify($password, $post['delpass'])) {
            throw new UserError(__('Wrong password.'), 403);
        }
        $thread = $this->app->db->one('SELECT archived_at FROM threads WHERE board = ? AND no = ?', [$board, $post['thread']]);
        if ($thread['archived_at'] !== null) {
            throw new UserError(__('This thread is archived.'), 403);
        }
        $this->app->boards->deletePost($board, $no, $fileOnly);
    }
}
