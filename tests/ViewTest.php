<?php
declare(strict_types=1);

function boardPage(App $app, ?array $staff = null): string
{
    $board = $app->boards->get('t');
    return (new View($app, $staff))->board($board, $app->boards->index($board, 1), 'pw');
}

test('view: the Email field warns against personal addresses and is not autofilled', function () {
    $html = boardPage(site());
    contains('<th>Email</th>', $html);
    contains('placeholder="[don&#039;t put your personal email in here.]"', $html);
    contains('name="options" aria-label="Email" maxlength="100" autocomplete="off"', $html);
    lacks('>Options<', $html);
});

test('view: sage typed in the Email field is still honoured and never stored', function () {
    $app = site();
    [$a] = post($app, null);
    [$b] = post($app, null);
    $app->db->run('UPDATE threads SET bumped = no');
    post($app, $a, ['options' => 'sage me@example.test']);
    same([$b, $a], array_column($app->boards->catalog('t'), 'no'));
    lacks('me@example.test', json_encode($app->db->all('SELECT * FROM posts')));
});

test('view: staff are offered their capcode', function () {
    $html = boardPage(site(), ['username' => 'a', 'role' => 'admin', 'boards' => '*']);
    contains('Post with my capcode', $html);
    lacks('role badge', $html);
});

test('view: Oekaki boards get a row with size, Draw and Clear', function () {
    $html = boardPage(site(['drawing' => true]));
    foreach (['<th>Oekaki</th>', 'data-oekaki-width', 'data-oekaki-height', 'data-draw>Draw<', 'data-draw-clear>Clear<'] as $part) {
        contains($part, $html);
    }
    lacks('Oekaki', boardPage(site()));
});

test('view: without banner pictures a placeholder names the engine and version', function () {
    $html = boardPage(site());
    contains('<div class="banner placeholder"><b>Channel</b><small>v' . App::VERSION . '</small></div>', $html);
    lacks('img/banners', $html);
});

test('view: the placeholder shows the engine name, not the site name', function () {
    $app = site();
    $app->setSetting('site', 'Somewhere');
    contains('<b>Channel</b>', boardPage($app));
});

test('view: the front page shows the owner\'s site name and no engine logo', function () {
    $app = site();
    $app->setSetting('site', 'Somewhere');
    $html = (new View($app, null))->home();
    contains('<h1>Somewhere</h1>', $html);
    lacks('img/logo', $html);
    lacks('class="logo"', $html);
});

test('view: board pages show a banner picture and ignore other files', function () {
    $app = site();
    $banners = dirname($app->config['uploads']) . '/img/banners';
    mkdir($banners, 0777, true);
    file_put_contents("$banners/only.PNG", 'x');
    file_put_contents("$banners/notes.txt", 'x');
    $view = new View($app, null);
    for ($i = 0; $i < 5; $i++) {
        $html = $view->board($app->boards->get('t'), $app->boards->index($app->boards->get('t'), 1), 'pw');
        contains('img/banners/only.PNG', $html);
        lacks('notes.txt', $html);
        lacks('placeholder">', $html);
    }
});
