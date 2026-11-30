<?php
declare(strict_types=1);

/** Read-only JSON feed using the field names of 4chan's published API. Only listed fields leave the server. */
final class Api
{
    public static function post(App $app, array $board, array $row): array
    {
        $opening = $row['no'] === $row['thread'];
        $out = ['no' => $row['no'], 'resto' => $opening ? 0 : $row['thread'], 'time' => $row['time'], 'name' => $row['name']];
        foreach (['trip' => 'trip', 'capcode' => 'capcode', 'poster_id' => 'id', 'subject' => 'sub'] as $column => $key) {
            if ($row[$column] !== '') {
                $out[$key] = $row[$column];
            }
        }
        if ($row['country'] !== '') {
            $out['country'] = $row['country'];
            $out['country_name'] = Geo::name($row['country']);
        }
        if ($row['comment'] !== '') {
            $out['com'] = Format::render($row['comment'], $board['id'], $app->boards->link(...), $board['spoilers'], $board['math']);
        }
        if ($row['ext'] !== '') {
            if ($row['filedeleted']) {
                $out['filedeleted'] = 1;
            } else {
                foreach (['tim', 'filename', 'ext', 'fsize', 'w', 'h', 'tn_w', 'tn_h', 'spoiler'] as $key) {
                    $out[$key] = $row[$key];
                }
            }
        }
        return $out;
    }

    private static function threadFields(array $thread): array
    {
        return [
            'replies' => $thread['replies'], 'images' => $thread['images'], 'sticky' => $thread['sticky'],
            'closed' => $thread['closed'], 'archived' => $thread['archived_at'] === null ? 0 : 1,
            'last_modified' => $thread['modified'],
        ];
    }

    public static function boards(App $app): array
    {
        return ['boards' => array_map(fn ($b) => [
            'board' => $b['id'], 'title' => $b['title'], 'meta_description' => $b['description'], 'ws_board' => $b['nsfw'] ? 0 : 1,
            'per_page' => $b['per_page'], 'pages' => $b['pages'], 'bump_limit' => $b['bump_limit'], 'image_limit' => $b['image_limit'],
            'max_comment_chars' => $b['max_comment'], 'max_filesize' => $b['max_file'],
        ], $app->boards->all())];
    }

    public static function catalog(App $app, string $boardId): array
    {
        $board = $app->boards->require($boardId);
        $pages = [];
        foreach (array_chunk($app->boards->catalog($boardId), $board['per_page']) as $i => $threads) {
            $pages[] = ['page' => $i + 1, 'threads' => array_map(
                fn ($t) => self::post($app, $board, $t) + self::threadFields($t), $threads)];
        }
        return $pages;
    }

    public static function thread(App $app, string $boardId, int $no): array
    {
        $board = $app->boards->require($boardId);
        $thread = $app->boards->thread($boardId, $no) ?? throw new UserError(__('That thread does not exist.'), 404);
        $posts = array_map(fn ($p) => self::post($app, $board, $p), $thread['posts']);
        $posts[0] += self::threadFields($thread);
        return ['posts' => $posts];
    }
}
