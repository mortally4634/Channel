<?php
declare(strict_types=1);

/** A folder and database shaped like a vichan install with board /old/. */
function vichanSource(): array
{
    $dir = sys_get_temp_dir() . '/vichan-' . bin2hex(random_bytes(5));
    mkdir("$dir/old/src", 0777, true);
    copy(image('png', 300, 200, 5), "$dir/old/src/111.png");
    $db = new Db("sqlite:$dir/source.sqlite");
    $db->run('CREATE TABLE boards (uri TEXT, title TEXT, subtitle TEXT)');
    $db->run("INSERT INTO boards VALUES ('old', 'Old &amp; board', 'sub')");
    $db->run('CREATE TABLE posts_old (id INTEGER, thread INTEGER, subject TEXT, email TEXT, name TEXT, trip TEXT, capcode TEXT,
        body TEXT, body_nomarkup TEXT, time INTEGER, bump INTEGER, files TEXT, num_files INTEGER, password TEXT, ip TEXT,
        sticky INTEGER, locked INTEGER)');
    $add = fn (array $row) => $db->run('INSERT INTO posts_old VALUES (' . implode(',', array_fill(0, 17, '?')) . ')', $row);
    $files = json_encode([['file' => '111.png', 'thumb' => '111.png', 'filename' => 'cat.png', 'extension' => 'png']]);
    $add([10, null, 'Hello', '', 'Anonymous', '!abc', 'Mod', '<p>x</p>', "**secret** text\n<tinyboard flag>nz</tinyboard>\n<tinyboard flag alt>New Zealand</tinyboard>", 1000, 3000, $files, 1, 'p', '203.0.113.5', 1, 0]);
    $add([11, 10, '', '', 'Bob', '', '', '<p>y</p>', '>>10 hi', 2000, null, null, 0, 'p', 'hashed-nonsense', 0, 0]);
    $add([15, 10, '', '', 'Eve', '', '', '', 'gone file', 3000, null, json_encode([['file' => '../../../etc/passwd', 'filename' => 'x', 'extension' => 'png']]), 1, '', '', 0, 0]);
    $add([20, 999, '', '', 'Orphan', '', '', '', 'no thread', 4000, null, null, 0, '', '', 0, 0]);
    return [$db, $dir];
}

test('import: vichan posts, numbers, files and flags come across', function () {
    $app = site();
    [$source, $dir] = vichanSource();
    $report = (new VichanImporter($app, $source, $dir))->run('old', 'old');
    same([1, 3, 1], [$report['threads'], $report['posts'], $report['files']]);
    same(2, count($report['skipped']));
    same('Old & board', $app->boards->get('old')['title']);
    $thread = $app->boards->thread('old', 10);
    [$op, $reply] = $thread['posts'];
    same([10, '[spoiler]secret[/spoiler] text', '!abc', 'moderator', 'NZ', '203.0.113.5', 1000, ''],
        [$op['no'], $op['comment'], $op['trip'], $op['capcode'], $op['country'], $op['ip'], $op['time'], $op['delpass']]);
    same(['.png', 'cat', 300, 200], [$op['ext'], $op['filename'], $op['w'], $op['h']]);
    same(true, is_file($app->boards->thumbPath('old', $op)));
    same(['', '>>10 hi'], [$reply['ip'], $reply['comment']]);
    same([2, 0, 1], [$thread['replies'], $thread['images'], $thread['sticky']]);
    [, $next] = $app->posting->create('old', 10, ['comment' => 'new'], null, '10.0.0.1', null);
    same(true, $next > 15);
});

test('import: refuses a board that already has posts', function () {
    $app = site();
    post($app, null);
    [$source, $dir] = vichanSource();
    refused('already', fn () => (new VichanImporter($app, $source, $dir))->run('old', 't'));
});

test('import: unknown source board is refused and nothing is created', function () {
    $app = site();
    [$source, $dir] = vichanSource();
    refused('not found', fn () => (new VichanImporter($app, $source, $dir))->run('nope', 'nope'));
    same(null, $app->boards->get('nope'));
});

test('import: TinyIB HTML messages become plain post text', function () {
    $app = site();
    $dir = sys_get_temp_dir() . '/tinyib-' . bin2hex(random_bytes(5));
    mkdir("$dir/src", 0777, true);
    copy(image('jpeg', 100, 80, 3), "$dir/src/5.jpg");
    $db = new Db("sqlite:$dir/tinyib.db");
    $db->run('CREATE TABLE b_posts (id INTEGER, parent INTEGER, timestamp INTEGER, bumped INTEGER, ip TEXT, name TEXT, tripcode TEXT,
        subject TEXT, message TEXT, file TEXT, file_original TEXT, moderated INTEGER, stickied INTEGER, locked INTEGER)');
    $add = fn (array $row) => $db->run('INSERT INTO b_posts VALUES (' . implode(',', array_fill(0, 14, '?')) . ')', $row);
    $add([1, 0, 100, 200, '', 'A &amp; B', 'xyz', 's &lt;3', '<span class="unkfunc">&gt;quoted</span><br><span class="spoiler">hid</span><br><a href="res/1.html#1">&gt;&gt;1</a> &lt;b&gt;', '5.jpg', 'photo.jpg', 1, 0, 1]);
    $add([2, 1, 200, 200, '', '', '', '', 'held for approval', '', '', 0, 0, 0]);
    $report = (new TinyIbImporter($app, $db, $dir, 'b_posts'))->run('b', 'bb');
    same([1, 1, 1], [$report['threads'], $report['posts'], $report['files']]);
    $thread = $app->boards->thread('bb', 1);
    $op = $thread['posts'][0];
    same(['A & B', '!xyz', 's <3', ">quoted\n[spoiler]hid[/spoiler]\n>>1 <b>", 'photo'], [$op['name'], $op['trip'], $op['subject'], $op['comment'], $op['filename']]);
    same(1, $thread['closed']);
});

test('import: a table name cannot inject SQL', function () {
    $app = site();
    [$source, $dir] = vichanSource();
    refused('table', fn () => (new TinyIbImporter($app, $source, $dir, 'x; DROP TABLE boards'))->run('b', 'b'));
});
