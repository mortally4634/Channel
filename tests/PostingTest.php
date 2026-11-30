<?php
declare(strict_types=1);

test('posting: a thread and a reply are stored with rising numbers', function () {
    $app = site();
    [$thread, $op] = post($app, null);
    [$same, $reply] = post($app, $thread);
    same($thread, $op);
    same($thread, $same);
    same($op + 1, $reply);
    same(2, count($app->boards->thread('t', $thread)['posts']));
});

test('posting: a new thread needs a file', function () {
    $app = site();
    refused('file', fn () => $app->posting->create('t', null, ['comment' => 'x'], null, '10.0.0.1', null));
});

test('posting: a reply needs a comment or a file', function () {
    $app = site();
    [$thread] = post($app, null);
    refused('comment', fn () => post($app, $thread, ['comment' => "  \n "]));
});

test('posting: unknown board or thread is refused', function () {
    $app = site();
    refused('thread', fn () => post($app, 999));
    refused('board', fn () => $app->posting->create('nope', null, [], null, '10.0.0.1', null));
});

test('posting: comment length limit', function () {
    $app = site(['max_comment' => 10]);
    refused('long', fn () => post($app, null, ['comment' => str_repeat('é', 11)]));
});

test('posting: sage does not bump', function () {
    $app = site();
    [$a] = post($app, null);
    [$b] = post($app, null);
    $app->db->run('UPDATE threads SET bumped = no');
    post($app, $a, ['options' => 'sage']);
    same([$b, $a], array_column($app->boards->catalog('t'), 'no'));
    post($app, $a);
    same([$a, $b], array_column($app->boards->catalog('t'), 'no'));
});

test('posting: replies past the bump limit do not bump', function () {
    $app = site(['bump_limit' => 1]);
    [$a] = post($app, null);
    [$b] = post($app, null);
    $app->db->run('UPDATE threads SET bumped = no');
    post($app, $a);
    $app->db->run('UPDATE threads SET bumped = no');
    post($app, $a);
    same([$b, $a], array_column($app->boards->catalog('t'), 'no'));
});

test('posting: image limit refuses further files', function () {
    $app = site(['image_limit' => 1]);
    [$t] = post($app, null);
    post($app, $t, [], upload(image('png', 20, 20, 1)));
    refused('image limit', fn () => post($app, $t, [], upload(image('png', 20, 20, 2))));
});

test('posting: the same file cannot be posted twice in a thread', function () {
    $app = site();
    $path = image();
    [$t] = post($app, null, [], upload($path));
    refused('duplicate', fn () => post($app, $t, [], upload($path)));
});

test('posting: cooldown between replies from one address', function () {
    $app = site(['reply_cooldown' => 60]);
    [$t] = post($app, null);
    post($app, $t);
    refused('wait', fn () => post($app, $t));
    post($app, $t, [], null, '10.0.0.2');
});

test('posting: threads past the last page are archived, stickies kept', function () {
    $app = site(['per_page' => 1, 'pages' => 2]);
    [$a] = post($app, null);
    $app->boards->setFlag('t', $a, 'sticky', true);
    [$b] = post($app, null);
    $app->db->run('UPDATE threads SET bumped = no');
    [$c] = post($app, null);
    same([$a, $c], array_column($app->boards->catalog('t'), 'no'));
    same([$b], array_column($app->boards->archive('t'), 'no'));
    refused('archived', fn () => post($app, $b));
});

test('posting: expired archived threads and their files are removed', function () {
    $app = site(['per_page' => 1, 'pages' => 1, 'archive_days' => 1]);
    [$a] = post($app, null);
    $file = $app->boards->filePath('t', $app->boards->thread('t', $a)['posts'][0]);
    post($app, null);
    same(true, is_file($file));
    $app->boards->maintain(time() + 2 * 86400);
    same(null, $app->boards->thread('t', $a));
    same(false, is_file($file));
});

test('posting: closed threads refuse visitors', function () {
    $app = site();
    [$t] = post($app, null);
    $app->boards->setFlag('t', $t, 'closed', true);
    refused('closed', fn () => post($app, $t));
});

test('posting: the tripcode password and delete password are never stored', function () {
    $app = site();
    [$t] = post($app, null, ['name' => 'a#hunter2', 'password' => 'delpass9']);
    $row = json_encode($app->db->all('SELECT * FROM posts'));
    lacks('hunter2', $row);
    lacks('delpass9', $row);
});

test('posting: forced anonymity ignores the name', function () {
    $app = site(['forced_anon' => true]);
    [$t] = post($app, null, ['name' => 'Bob#x']);
    $op = $app->boards->thread('t', $t)['posts'][0];
    same(['Anonymous', ''], [$op['name'], $op['trip']]);
});

test('posting: poster IDs match within a thread and differ by address', function () {
    $app = site(['poster_ids' => true]);
    [$t] = post($app, null);
    post($app, $t);
    post($app, $t, [], null, '10.0.0.2');
    $ids = array_column($app->boards->thread('t', $t)['posts'], 'poster_id');
    same($ids[0], $ids[1]);
    same(false, $ids[0] === $ids[2]);
});

test('posting: visitors delete their own post only with the password', function () {
    $app = site();
    [$t] = post($app, null);
    [, $r] = post($app, $t, ['password' => 'mine']);
    refused('password', fn () => $app->posting->deleteOwn('t', $r, 'wrong', false));
    $app->posting->deleteOwn('t', $r, 'mine', false);
    same(1, count($app->boards->thread('t', $t)['posts']));
});

test('posting: deleting the opening post removes the thread', function () {
    $app = site();
    [$t] = post($app, null);
    post($app, $t);
    $app->posting->deleteOwn('t', $t, 'pw', false);
    same(null, $app->boards->thread('t', $t));
    same([], $app->db->all('SELECT * FROM posts'));
});
