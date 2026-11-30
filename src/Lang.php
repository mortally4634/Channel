<?php
declare(strict_types=1);

/**
 * Translations. English text is the key; lang/<code>.php supplies the others.
 * To add a language, copy a file in lang/ and translate its values.
 */
final class Lang
{
    /** Phrases the browser script shows. */
    public const JS = [
        'Quick reply', 'Clicking a post number opens a floating reply box.', 'Quote previews', 'Hovering a >>link shows that post.',
        'Backlinks', 'Each post lists the replies that quote it.', 'Local time', 'Show dates in your time zone.',
        'Hide buttons', 'Let the post menu hide threads and posts.', 'Thread watcher', 'Keep a list of threads and see new replies.',
        'Image hover', 'Hovering a thumbnail shows the full image.', 'Auto-update threads', 'Check for new replies without pressing Update.',
        'Keyboard shortcuts', 'Press ? to see them.', '(You)', '(OP)', 'just now', '{n} minutes ago', '{n} hours ago', '{n} days ago',
        'Post menu', 'Report post', 'Delete my post', 'This cannot be undone. Continue?', 'Subject', 'Hide post', 'Show post', 'Hide thread', 'Show thread', 'Watch thread', 'Unwatch thread',
        'Close video', 'Chosen file', '1 minute ago', '1 hour ago', '1 day ago', '1 new post', 'The server sent an unreadable reply.', 'Posting failed.',
        'Could not reach the server. Your comment is still here.', 'Reply to thread No.{n}', 'Name', 'Email', '[don\'t put your personal email in here.]', 'Comment',
        'Type the code', 'Close', 'Settings', 'Save and reload', 'Update thread', 'Expand or shrink all images',
        'Go to board', 'Go to catalog', 'Close panels', 'This list', 'Stop watching', 'gone', 'Thread Watcher', 'Thread {n}',
        'Updating...', '{n} new posts', 'No new posts', 'This thread is gone.', 'Update failed.',
        'Pen', 'Eraser', 'Fill', 'Pick colour', 'Line', 'Rectangle', 'Ellipse', 'Colour', 'Size', 'Opacity', 'Undo', 'Redo',
        'Clear', 'Width', 'Height', 'New canvas', 'Finish', 'Cancel', 'Discard this Oekaki?',
    ];

    private static string $code = 'en';
    private static array $table = [];

    /** @return array<string, string> code => the language's own name */
    public static function available(): array
    {
        $list = ['en' => 'English'];
        foreach (glob(__DIR__ . '/../lang/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            if (preg_match('/^[a-z]{2}(-[A-Z]{2})?$/', $code)) {
                $list[$code] = (require $file)['name'];
            }
        }
        return $list;
    }

    public static function set(string $code): void
    {
        self::$code = isset(self::available()[$code]) ? $code : 'en';
        self::$table = self::$code === 'en' ? [] : (require __DIR__ . '/../lang/' . self::$code . '.php')['phrases'];
    }

    public static function current(): string
    {
        return self::$code;
    }

    public static function translate(string $english): string
    {
        return self::$table[$english] ?? $english;
    }

    /** The browser script's phrases in the current language; empty for English. */
    public static function script(): array
    {
        return array_intersect_key(self::$table, array_flip(self::JS));
    }
}
