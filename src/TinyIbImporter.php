<?php
declare(strict_types=1);

/** TinyIB in database mode: one posts table, files in src/ inside the board folder. */
final class TinyIbImporter extends Importer
{
    public function __construct(App $app, Db $source, string $dir, private string $table)
    {
        parent::__construct($app, $source, $dir);
    }

    protected function board(string $board): array
    {
        self::name($this->table);
        try {
            $this->source->one("SELECT id, parent FROM {$this->table} LIMIT 1");
        } catch (PDOException) {
            throw new UserError(__('The posts table was not found in the source database.'), 404);
        }
        return ['title' => $board, 'description' => ''];
    }

    /** TinyIB (and old Tinyboard) keep comments as HTML. */
    public static function fromHtml(string $html): string
    {
        $text = preg_replace('~<br\s*/?>\r?\n?~i', "\n", $html);
        $text = preg_replace('~<span class="spoiler">(.*?)</span>~is', '[spoiler]$1[/spoiler]', (string) $text);
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim($text, "\r\n");
    }

    protected function posts(string $board): iterable
    {
        foreach ($this->source->run("SELECT * FROM {$this->table} ORDER BY id") as $row) {
            if (isset($row['moderated']) && !$row['moderated']) {
                continue; // Still awaiting approval, so never public.
            }
            $file = (string) ($row['file'] ?? '');
            // An embed stores HTML in the file column instead of a file name.
            $file = $file === '' || str_starts_with($file, '<') ? null
                : ['path' => $this->path('src', $file), 'name' => self::decode($row['file_original'] ?? '') ?: $file, 'spoiler' => false];
            yield [
                'no' => (int) $row['id'], 'thread' => (int) $row['parent'],
                'name' => self::decode($row['name'] ?? ''),
                'trip' => ($row['tripcode'] ?? '') !== '' ? '!' . $row['tripcode'] : '', 'capcode' => '',
                'subject' => self::decode($row['subject'] ?? ''), 'comment' => self::fromHtml((string) $row['message']),
                'time' => (int) $row['timestamp'], 'ip' => (string) ($row['ip'] ?? ''), 'country' => '',
                'sticky' => !empty($row['stickied']), 'closed' => !empty($row['locked']),
                'bumped' => (int) ($row['bumped'] ?? $row['timestamp']), 'file' => $file,
            ];
        }
    }
}
