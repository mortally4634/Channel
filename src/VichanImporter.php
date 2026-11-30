<?php
declare(strict_types=1);

/** vichan and Tinyboard: a `boards` table, one `posts_<board>` table each, files in <board>/src/. */
final class VichanImporter extends Importer
{
    public function __construct(App $app, Db $source, string $dir, private string $prefix = '')
    {
        parent::__construct($app, $source, $dir);
        if ($prefix !== '') {
            self::name($prefix);
        }
    }

    protected function board(string $board): array
    {
        $row = $this->source->one("SELECT * FROM {$this->prefix}boards WHERE uri = ?", [$board])
            ?? throw new UserError(__('That board was not found in the source database.'), 404);
        return ['title' => self::decode($row['title']), 'description' => self::decode($row['subtitle'] ?? '')];
    }

    protected function posts(string $board): iterable
    {
        foreach ($this->source->run("SELECT * FROM {$this->prefix}posts_$board ORDER BY id") as $row) {
            $raw = (string) ($row['body_nomarkup'] ?? '');
            $country = preg_match('~<tinyboard flag>\s*([a-z]{2})\s*</tinyboard>~i', $raw . ($row['body'] ?? ''), $m) ? $m[1] : '';
            $comment = $raw !== '' ? $this->plain($raw) : TinyIbImporter::fromHtml((string) ($row['body'] ?? ''));
            $capcode = ['admin' => 'admin', 'mod' => 'moderator', 'janitor' => 'janitor'][strtolower((string) ($row['capcode'] ?? ''))] ?? '';
            yield [
                'no' => (int) $row['id'], 'thread' => (int) ($row['thread'] ?? 0),
                'name' => self::decode($row['name'] ?? ''), 'trip' => (string) ($row['trip'] ?? ''), 'capcode' => $capcode,
                'subject' => self::decode($row['subject'] ?? ''), 'comment' => $comment,
                'time' => (int) $row['time'], 'ip' => (string) ($row['ip'] ?? ''), 'country' => $country,
                'sticky' => !empty($row['sticky']), 'closed' => !empty($row['locked']),
                'bumped' => (int) ($row['bump'] ?? $row['time']), 'file' => $this->file($board, $row),
            ];
        }
    }

    private function plain(string $raw): string
    {
        // Remove vichan's own data tags, then restore any the poster typed.
        $text = preg_replace('~<tinyboard (?!escape )[\w\s]+>.*?</tinyboard>~us', '', $raw);
        $text = str_replace('<tinyboard escape ', '<tinyboard ', (string) $text);
        $text = preg_replace('~\*\*(.+?)\*\*~u', '[spoiler]$1[/spoiler]', (string) $text);
        return trim((string) $text, "\r\n");
    }

    private function file(string $board, array $row): ?array
    {
        if (!empty($row['files'])) {
            $files = json_decode((string) $row['files'], true);
            $first = is_array($files) ? (array_values($files)[0] ?? null) : null; // Channel keeps one file per post.
        } else {
            $first = !empty($row['file']) ? $row : null; // Older Tinyboard columns.
        }
        $stored = (string) ($first['file'] ?? '');
        if ($stored === '' || $stored === 'deleted') {
            return null;
        }
        $name = (string) ($first['filename'] ?? $stored);
        return ['path' => $this->path($board, 'src', $stored), 'name' => $name, 'spoiler' => ($first['thumb'] ?? '') === 'spoiler'];
    }
}
