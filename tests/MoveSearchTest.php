<?php
declare(strict_types=1);

function twoBoards(): App
{
    $app = site();
    $app->boards->save('g', ['title' => 'Other board', 'category' => 'Misc'], ['captcha' => false, 'thread_cooldown' => 0, 'reply_cooldown' => 0]);
    return $app;
}

test('move: the thread gets new numbers, files and fixed quote links', function () {
    $app = twoBoards();
    [$stay] = post($app, null);                                   // t/1
    $app->posting->create('g', null, ['comment' => 'x'], upload(image('png', 30, 30, 200)), '10.0.0.9', null); // g/1
    [$t] = post($app, null);                                      // t/2
    post($app, $t, ['comment' => ">>2 yes\n>>1 elsewhere\n[code]>>2[/code]"]); // t/3
    $old = $app->boards->thread('t', $t)['posts'][0];
    $new = $app->mod->move(staff($app, 'moderator'), 't', $t, 'g');
    same(2, $new);
    same(null, $app->boards->thread('t', $t));
    $moved = $app->boards->thread('g', $new);
    same([2, 3], array_column($moved['posts'], 'no'));
    same(">>2 yes\n>>>/t/1 elsewhere\n[code]>>2[/code]", $moved['posts'][1]['comment']);
    same(1, $moved['replies']);
    same(true, is_file($app->boards->filePath('g', $moved['posts'][0])));
    same(true, is_file($app->boards->thumbPath('g', $moved['posts'][0])));
    same(false, is_file($app->boards->filePath('t', $old)));
    same(['g', 3], $app->boards->movedTo('t', 3));
    same('/g/thread/2#p3', $app->boards->link('t', 3));
});

test('move: moving twice keeps old links working', function () {
    $app = twoBoards();
    [$t] = post($app, null);
    $mod = staff($app, 'moderator');
    $there = $app->mod->move($mod, 't', $t, 'g');
    $back = $app->mod->move($mod, 'g', $there, 't');
    same(['t', $back], $app->boards->movedTo('t', $t));
});

test('move: needs permission on both boards and a real opening post', function () {
    $app = twoBoards();
    [$t] = post($app, null);
    [, $r] = post($app, $t);
    refused('permission', fn () => $app->mod->move(staff($app, 'janitor'), 't', $t, 'g'));
    refused('permission', fn () => $app->mod->move(staff($app, 'moderator', 't'), 't', $t, 'g'));
    refused('thread', fn () => $app->mod->move(staff($app, 'moderator'), 't', $r, 'g'));
    refused('different', fn () => $app->mod->move(staff($app, 'moderator'), 't', $t, 't'));
});

test('search: finds text, and treats wildcards literally', function () {
    $app = twoBoards();
    post($app, null, ['comment' => 'The Quick Fox']);
    post($app, null, ['comment' => '100% sure', 'subject' => 'under_score']);
    post($app, null, ['comment' => '100 times']);
    $mod = staff($app, 'moderator');
    $find = fn (array $c) => array_column($app->mod->search($mod, $c)['posts'], 'no');
    same([1], $find(['q' => 'quick fox']));
    same([2], $find(['q' => '100%']));
    same([2], $find(['q' => 'r_s']));
    same([3], $find(['no' => '3', 'board' => 't']));
    refused('search for', fn () => $app->mod->search($mod, []));
});

test('search: is limited to the staff member\'s boards and powers', function () {
    $app = twoBoards();
    post($app, null, ['comment' => 'needle']);
    $app->posting->create('g', null, ['comment' => 'needle'], upload(image('png', 40, 40, 9)), '10.0.0.1', null);
    $janitor = staff($app, 'janitor', 'g');
    same(['g'], array_column($app->mod->search($janitor, ['q' => 'needle'])['posts'], 'board'));
    refused('permission', fn () => $app->mod->search($janitor, ['ip' => '10.0.0.1']));
    same(2, count($app->mod->search(staff($app, 'moderator'), ['ip' => '10.0.0.1'])['posts']));
});
