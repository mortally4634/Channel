<?php
declare(strict_types=1);

/**
 * Copies one board from another engine into an empty Channel board. Post numbers
 * are kept so quote links still work. Deletion passwords and bans are not copied.
 * Subclasses only describe how the other engine stores its posts.
 */
abstract class Importer
{
    public function __construct(protected App $app, protected Db $source, protected string $dir)
    {
        $this->dir = rtrim($dir, '/\\');
    }

    /** @return array{title: string, description: string} or throws if the board is not there */
    abstract protected function board(string $board): array;

    /**
     * Posts in number order, each with: no, thread (0 for an opening post), name, trip, capcode, subject,
     * comment, time, ip, country, sticky, closed, bumped (time), file (null or [path, name, spoiler]).
     */
    abstract protected function posts(string $board): iterable;

    protected static function name(string $value): string
    {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $value)) {
            throw new UserError(__('Board and table names may only use letters, digits and underscores.'));
        }
        return $value;
    }

    protected static function decode(?string $text): string
    {
        return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** A file inside the source folder. Only the last part of a stored name is used. */
    protected function path(string ...$parts): string
    {
        return $this->dir . '/' . implode('/', array_map(fn ($p) => basename(str_replace('\\', '/', $p)), $parts));
    }

    /** @return array{threads: int, posts: int, files: int, skipped: string[]} */
    public function run(string $from, string $to): array
    {
        self::name($from);
        $db = $this->app->db;
        $info = $this->board($from);
        $existing = $this->app->boards->get($to);
        if ($existing && ($existing['next_no'] > 0 || $db->one('SELECT no FROM posts WHERE board = ?', [$to]))) {
            throw new UserError(__('The target board already has posts. Import into a new or unused board.'));
        }
        $dir = $this->app->config['uploads'] . "/$to";
        $report = ['threads' => 0, 'posts' => 0, 'files' => 0, 'skipped' => []];
        $written = [];
        try {
            $db->transaction(function () use ($db, $from, $to, $info, $existing, $dir, &$report, &$written) {
                if (!$existing) {
                    $this->app->boards->save($to, ['title' => $info['title'] ?: $to, 'category' => __('Imported')],
                        ['description' => $info['description']]);
                }
                $limits = ['max_file' => PHP_INT_MAX, 'video' => true] + $this->app->boards->get($to);
                $threads = [];
                $highest = 0;
                foreach ($this->posts($from) as $post) {
                    $no = $post['no'];
                    $thread = $post['thread'] ?: $no;
                    if ($post['thread'] && !isset($threads[$thread])) {
                        $report['skipped'][] = "No.$no: " . __('its thread is missing');
                        continue;
                    }
                    $file = ['tim' => '', 'ext' => '', 'filename' => '', 'fsize' => 0, 'w' => 0, 'h' => 0,
                        'tn_w' => 0, 'tn_h' => 0, 'filehash' => '', 'spoiler' => 0];
                    if ($post['file'] !== null) {
                        try {
                            if (!is_file($post['file']['path'])) {
                                throw new UserError(__('file not found'));
                            }
                            $media = $this->app->media->inspect($post['file']['path'], $post['file']['name'], $limits);
                            $tim = (string) ($post['time'] * 1000) . sprintf('%06d', $no % 1000000);
                            $written[] = "$dir/$tim";
                            $saved = $this->app->media->save($post['file']['path'], $media, $dir, $tim, $post['thread'] ? 125 : 250);
                            $file = ['tim' => $tim, 'ext' => $media['ext'], 'filename' => $media['filename'], 'w' => $media['w'],
                                'h' => $media['h'], 'filehash' => $media['hash'], 'spoiler' => (int) $post['file']['spoiler']] + $saved + $file;
                            $report['files']++;
                        } catch (UserError $e) {
                            $report['skipped'][] = "No.$no: " . $e->getMessage();
                        }
                    }
                    $row = [
                        'board' => $to, 'no' => $no, 'thread' => $thread,
                        'name' => mb_substr($post['name'] !== '' ? $post['name'] : __('Anonymous'), 0, 100),
                        'trip' => mb_substr($post['trip'], 0, 20), 'capcode' => $post['capcode'],
                        'subject' => mb_substr($post['subject'], 0, 100), 'comment' => mb_strcut($post['comment'], 0, 60000),
                        'time' => $post['time'], 'ip' => filter_var($post['ip'], FILTER_VALIDATE_IP) ? $post['ip'] : '',
                        'delpass' => '', 'poster_id' => '', 'filedeleted' => 0, 'country' => Geo::code($post['country']),
                    ] + $file;
                    $db->run('INSERT INTO posts (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')',
                        array_values($row));
                    if (!$post['thread']) {
                        $threads[$no] = ['sticky' => (int) $post['sticky'], 'closed' => (int) $post['closed'], 'bumped' => $post['bumped'],
                            'bump_no' => $no, 'replies' => 0, 'images' => 0, 'modified' => $post['time']];
                        $report['threads']++;
                    } else {
                        $t = &$threads[$thread];
                        $t['replies']++;
                        $t['images'] += $file['ext'] !== '' ? 1 : 0;
                        $t['modified'] = max($t['modified'], $post['time']);
                        // Channel orders threads by the number of the post that last bumped them.
                        if ($post['time'] <= $t['bumped']) {
                            $t['bump_no'] = max($t['bump_no'], $no);
                        }
                        unset($t);
                    }
                    $highest = max($highest, $no);
                    $report['posts']++;
                }
                foreach ($threads as $no => $t) {
                    $db->run('INSERT INTO threads (board, no, sticky, closed, bumped, modified, replies, images) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                        [$to, $no, $t['sticky'], $t['closed'], $t['bump_no'], $t['modified'], $t['replies'], $t['images']]);
                }
                $db->run('UPDATE boards SET next_no = ? WHERE id = ?', [$highest, $to]);
            });
        } catch (Throwable $e) {
            foreach ($written as $prefix) {
                array_map('unlink', glob("$prefix*") ?: []);
            }
            throw $e;
        }
        return $report;
    }
}
