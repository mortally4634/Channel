<?php
// End-to-end check over HTTP: php tests/web.php
// Installs a throwaway copy of Channel, starts PHP's built-in server and uses it like a browser.
declare(strict_types=1);

require __DIR__ . '/helpers.php';

$root = sys_get_temp_dir() . '/channel-web-' . bin2hex(random_bytes(5));
mkdir($root);
foreach (['src', 'public', 'lang', 'captcha'] as $dir) {
    exec('cp -r ' . escapeshellarg(__DIR__ . "/../$dir") . ' ' . escapeshellarg("$root/$dir"), result_code: $code);
}
exec('rm -rf ' . escapeshellarg("$root/public/uploads") . '/*');
copy(__DIR__ . '/../import.php', "$root/import.php");
$log = "$root/server.log";
$server = proc_open(['php', '-S', '127.0.0.1:8099', '-t', "$root/public", "$root/public/index.php"],
    [1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
usleep(500000);

function request(string $who, string $path, ?array $post = null, array $headers = []): array
{
    global $root;
    $curl = curl_init("http://127.0.0.1:8099$path");
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_COOKIEJAR => "$root/$who.cookies", CURLOPT_COOKIEFILE => "$root/$who.cookies",
    ]);
    if ($post !== null) {
        $files = array_filter($post, fn ($v) => $v instanceof CURLFile);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $files ? $post : http_build_query($post));
    }
    $raw = curl_exec($curl);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $result = [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), substr($raw, $size), substr($raw, 0, $size)];
    curl_close($curl);
    return $result;
}

function expect(string $label, int $status, array $response, string ...$needles): string
{
    [$code, $body] = $response;
    if ($code !== $status) {
        throw new RuntimeException("$label: status $code, wanted $status\n" . substr(strip_tags($body), 0, 600));
    }
    foreach ($needles as $needle) {
        if (!str_contains($body, $needle)) {
            throw new RuntimeException("$label: missing '$needle'\n" . substr($body, 0, 600));
        }
    }
    echo "ok  $label\n";
    return $body;
}

function token(string $who): string
{
    preg_match('/name="token" value="([a-f0-9]+)"/', request($who, '/admin/boards')[1], $m);
    return $m[1] ?? '';
}

$failed = false;
try {
    expect('uninstalled site sends you to setup', 302, request('admin', '/'));
    expect('setup page', 200, request('admin', '/install'), 'Setup key');
    $setup = ['site' => 'Testchan', 'username' => 'boss', 'password' => 'long-password-1', 'database' => 'sqlite', 'samples' => '1'];
    expect('wrong setup key refused', 403, request('admin', '/install', $setup + ['key' => 'nope']));
    $key = trim(file_get_contents("$root/data/setup-key.txt"));
    expect('setup completes', 302, request('admin', '/install', $setup + ['key' => $key]));
    expect('setup is locked afterwards', 404, request('admin', '/install'));

    expect('front page', 200, request('anon', '/'), 'Testchan', 'href="/gen/"', 'Popular Threads', 'Stats');
    expect('board page', 200, request('anon', '/gen/'), 'boardTitle', 'Start a New Thread', 'name="captcha"');
    expect('board without slash redirects', 302, request('anon', '/gen'));
    expect('unknown board', 404, request('anon', '/nope/'));
    expect('unknown thread', 404, request('anon', '/gen/thread/999'));
    expect('rules', 200, request('anon', '/rules'), 'Rules');
    expect('faq', 200, request('anon', '/faq'), 'FAQ');
    [$code, , $head] = request('anon', '/captcha');
    same(200, $code);
    contains('image/png', $head);
    contains('Content-Security-Policy', $head);

    $json = ['Accept: application/json'];
    $image = new CURLFile(image('png', 640, 480, 33), 'image/png', 'holiday.png');
    expect('captcha is required of visitors', 400,
        request('anon', '/post', ['board' => 'gen', 'resto' => '0', 'comment' => 'hi', 'file' => $image], $json), 'Verification');

    expect('login page', 200, request('admin', '/admin'), 'Password');
    expect('bad login', 403, request('other', '/admin/login', ['username' => 'boss', 'password' => 'wrong']));
    expect('login', 302, request('admin', '/admin/login', ['username' => 'boss', 'password' => 'long-password-1']));
    expect('report queue', 200, request('admin', '/admin'), 'Reports');
    foreach (['bans', 'boards', 'staff', 'text', 'filters', 'log'] as $page) {
        expect("admin $page page", 200, request('admin', "/admin/$page"));
    }
    $board = ['do' => 'board-save', 'id' => 'test', 'title' => 'Testing', 'category' => 'Misc', 'default_name' => 'Anonymous',
        'per_page' => '15', 'pages' => '10', 'bump_limit' => '300', 'image_limit' => '150', 'max_comment' => '2000',
        'thread_cooldown' => '0', 'reply_cooldown' => '0', 'max_file' => '4194304', 'archive_days' => '3', 'spoilers' => '1', 'flags' => '1'];
    expect('staff form without token refused', 403, request('admin', '/admin/action', $board));
    expect('visitors cannot use staff actions', 403, request('anon', '/admin/action', $board));
    expect('admin creates a board', 302, request('admin', '/admin/action', $board + ['token' => token('admin')]));

    expect('cross-site post refused', 403, request('anon', '/post', ['board' => 'test', 'resto' => '0'], ['Origin: http://evil.example']));
    $reply = expect('visitor starts a thread', 200, request('anon', '/post',
        ['board' => 'test', 'resto' => '0', 'subject' => 'First', 'comment' => "<img src=x onerror=alert(1)>\n>green", 'password' => 'pw1', 'file' => $image], $json), '"no":1');
    $page = expect('thread page', 200, request('anon', '/test/thread/1'), '&lt;img src=x onerror=alert(1)&gt;', 'class="quote"', 'holiday.png', 'Post a Reply');
    lacks('<img src=x', $page);
    preg_match('~src="(/uploads/test/\d+s\.jpg)"~', $page, $m);
    expect('thumbnail is served', 200, request('anon', $m[1]));

    expect('reply by ordinary form redirects to the post', 302,
        request('anon', '/post', ['board' => 'test', 'resto' => '1', 'comment' => '>>1 hello', 'password' => 'pw2']));
    expect('board index shows both', 200, request('anon', '/test/'), 'id="p1"', 'id="p2"', 'quotelink');
    expect('catalog', 200, request('anon', '/test/catalog'), 'First');
    expect('archive', 200, request('anon', '/test/archive'), 'archive');
    expect('catalog feed', 200, request('anon', '/test/catalog.json'), '"threads"');
    $feed = expect('thread feed', 200, request('anon', '/test/thread/1.json'), '"resto":1');
    lacks('127.0.0.1', $feed);
    expect('board feed', 200, request('anon', '/boards.json'), '"board":"test"');
    expect('addresses work without rewriting', 200, request('anon', '/index.php?/test/thread/1'), 'id="p2"');

    expect('wrong delete password', 403, request('anon', '/delete', ['board' => 'test', 'ids' => ['2'], 'password' => 'x', 'action' => 'delete']));
    expect('report form', 200, request('anon', '/report/test/2'), 'Spam');
    expect('report accepted', 200, request('anon', '/report/test/2', ['reason' => 'Spam']), 'Report sent');
    expect('report shows in queue', 200, request('admin', '/admin'), '/test/', 'Spam');
    expect('staff see mod links', 200, request('admin', '/test/thread/1'), '/admin/post/test/2');
    expect('mod tools', 200, request('admin', '/admin/post/test/2'), '127.0.0.1', 'Ban');
    expect('visitors cannot open mod tools', 403, request('anon', '/admin/post/test/2'));
    expect('own post deleted', 302, request('anon', '/delete', ['board' => 'test', 'ids' => ['2'], 'password' => 'pw2', 'action' => 'delete']));
    lacks('id="p2"', request('anon', '/test/thread/1')[1]);

    $footer = 'Running <a href="https://github.com/mortally4634/Channel" rel="noopener" target="_blank">Channel</a> v1.0.5.';
    expect('footer names the version and project', 200, request('anon', '/'), $footer, 'NuKoma and the Channel developers');

    [$code, , $head] = request('reader', '/language/es', headers: ['Referer: http://127.0.0.1:8099/test/']);
    same(302, $code);
    contains('Location: /test/', $head);
    expect('chosen language is used', 200, request('reader', '/test/'), 'lang="es"', 'Crear un hilo nuevo', 'id="strings"', 'Funciona con');
    [, , $head] = request('reader', '/language/fr', headers: ['Referer: https://evil.example//evil.example/']);
    contains("Location: /\r\n", $head);
    expect('English remains the default', 200, request('anon', '/test/'), 'lang="en"', 'Start a New Thread');

    $settings = ['do' => 'settings-save', 'language' => 'en', 'captcha_provider' => 'builtin', 'captcha_site_key' => '',
        'captcha_secret_key' => '', 'country_header' => 'CF-IPCountry'];
    expect('settings page', 200, request('admin', '/admin/settings'), 'Cloudflare Turnstile', 'hCaptcha', 'reCAPTCHA');
    expect('settings saved', 302, request('admin', '/admin/action', $settings + ['token' => token('admin')]));
    expect('post with a country', 200, request('anon', '/post',
        ['board' => 'test', 'resto' => '1', 'comment' => 'from far away'], [...$json, 'CF-IPCountry: NZ']), '"no":3');
    expect('flag is shown', 200, request('anon', '/test/thread/1'), 'img/flags/nz.svg', 'title="New Zealand"');
    expect('flag artwork is served', 200, request('anon', '/img/flags/nz.svg'), '<svg');

    expect('third-party service selected', 302, request('admin', '/admin/action',
        ['captcha_provider' => 'turnstile', 'captcha_site_key' => 'abc-site', 'captcha_secret_key' => 'abc-secret'] + $settings + ['token' => token('admin')]));
    expect('captcha on again', 302, request('admin', '/admin/action', $board + ['captcha' => '1', 'token' => token('admin')]));
    $widget = expect('widget replaces the built-in code', 200, request('anon', '/test/'), 'data-sitekey="abc-site"', 'challenges.cloudflare.com/turnstile');
    lacks('abc-secret', $widget);
    contains('frame-src \'self\' https://challenges.cloudflare.com', request('anon', '/test/')[2]);
    expect('missing token refused', 400, request('anon', '/post', ['board' => 'test', 'resto' => '1', 'comment' => 'x'], $json), 'Verification failed');
    lacks('abc-secret', request('admin', '/admin/settings')[1]);
    expect('back to built-in', 302, request('admin', '/admin/action', $settings + ['token' => token('admin')]));
    lacks('cloudflare', request('anon', '/test/')[2]);
    expect('captcha off', 302, request('admin', '/admin/action', $board + ['token' => token('admin')]));

    expect('search form', 200, request('admin', '/admin/search'), 'Search posts');
    expect('search finds a post', 200, request('admin', '/admin/search', ['q' => 'far away', 'token' => token('admin')]), 'id="p3"');
    expect('search needs the token', 403, request('admin', '/admin/search', ['q' => 'far']));
    expect('visitors cannot search', 403, request('anon', '/admin/search', ['q' => 'far']));

    expect('second thread', 200, request('anon', '/post', ['board' => 'test', 'resto' => '0', 'comment' => 'movable',
        'file' => new CURLFile(image('png', 90, 90, 77), 'image/png', 'm.png')], $json), '"no":4');
    expect('move offered', 200, request('admin', '/admin/post/test/4'), 'Move thread');
    [$code, , $head] = request('admin', '/admin/action', ['do' => 'move', 'board' => 'test', 'no' => '4', 'to' => 'art', 'token' => token('admin')]);
    same(302, $code);
    contains('Location: /art/thread/1', $head);
    [$code, , $head] = request('anon', '/test/thread/4');
    same(302, $code);
    contains('Location: /art/thread/1#p1', $head);
    $moved = expect('moved thread', 200, request('anon', '/art/thread/1'), 'movable');
    preg_match('~src="(/uploads/art/\d+s\.jpg)"~', $moved, $m);
    expect('moved file is served', 200, request('anon', $m[1]));

    mkdir("$root/old/tiny/src", 0777, true);
    copy(image('png', 60, 60, 12), "$root/old/tiny/src/9.png");
    $source = new PDO("sqlite:$root/old/tiny.db");
    $source->exec('CREATE TABLE posts (id INTEGER, parent INTEGER, timestamp INTEGER, bumped INTEGER, ip TEXT, name TEXT, tripcode TEXT,
        subject TEXT, message TEXT, file TEXT, file_original TEXT, moderated INTEGER, stickied INTEGER, locked INTEGER)');
    $source->exec("INSERT INTO posts VALUES (7, 0, 100, 100, '', 'Old', '', 'From before', 'imported text', '9.png', 'nine.png', 1, 0, 0)");
    unset($source);
    $command = 'php ' . escapeshellarg("$root/import.php") . ' tinyib --source=' . escapeshellarg("sqlite:$root/old/tiny.db")
        . ' --files=' . escapeshellarg("$root/old/tiny") . ' --board=old --table=posts 2>&1';
    $output = [];
    exec($command, $output, $status);
    same([0, 'Imported 1 threads, 1 posts and 1 files.'], [$status, end($output)]);
    expect('imported thread is online', 200, request('anon', '/old/thread/7'), 'imported text', 'From before', 'nine.png');
    exec($command, $again, $status);
    same(1, $status);

    lacks('katex', request('anon', '/test/')[1]);
    expect('maths and drawing switched on', 302, request('admin', '/admin/action', $board + ['math' => '1', 'drawing' => '1', 'token' => token('admin')]));
    expect('maths post', 200, request('anon', '/post', ['board' => 'test', 'resto' => '1', 'comment' => '[math]a^2[/math]'], $json));
    expect('maths and drawing on the page', 200, request('anon', '/test/thread/1'),
        '<span class="math">a^2</span>', 'vendor/katex/katex.min.js', 'js/draw.js', 'data-draw');
    expect('renderer is served', 200, request('anon', '/vendor/katex/katex.min.js'), 'katex');
    expect('drawing script is served', 200, request('anon', '/js/draw.js'), 'ChannelDraw');
    expect('maths and drawing off again', 302, request('admin', '/admin/action', $board + ['token' => token('admin')]));

    expect('sticky', 302, request('admin', '/admin/action', ['do' => 'sticky', 'board' => 'test', 'no' => '1', 'on' => '1', 'token' => token('admin')]));
    expect('ban the poster', 302, request('admin', '/admin/action',
        ['do' => 'ban', 'board' => 'test', 'no' => '1', 'reason' => 'Testing bans', 'days' => '1', 'scope' => 'all', 'token' => token('admin')]));
    expect('banned visitor cannot post', 403, request('anon', '/post', ['board' => 'test', 'resto' => '1', 'comment' => 'x'], $json), 'banned');
    $banned = expect('ban page', 200, request('anon', '/banned'), 'Testing bans', 'appeal');
    preg_match('/name="id" value="(\d+)"/', $banned, $m);
    expect('appeal', 200, request('anon', '/banned', ['id' => $m[1], 'appeal' => 'sorry']), 'appeal');
    expect('appeal reaches staff', 200, request('admin', '/admin/bans'), 'sorry');
    expect('log records actions', 200, request('admin', '/admin/log'), 'ban', 'boss');
    $account = ['username' => 'boss', 'password' => 'long-password-1'];
    expect('second device signs in', 302, request('laptop', '/admin/login', $account));
    expect('dashboard shows first steps', 200, request('admin', '/admin'), 'Getting started', 'Write your rules');
    expect('front page links staff to Manage', 200, request('admin', '/'), '>Manage</a>');
    lacks('>Manage</a>', request('anon', '/')[1]);
    expect('size entered in megabytes', 302, request('admin', '/admin/action', ['max_file_mb' => '2'] + $board + ['token' => token('admin')]));
    expect('confirmation is shown', 200, request('admin', '/admin/boards'), 'role="status">Saved.', 'name="max_file_mb" value="2"');
    lacks('role="status"', request('admin', '/admin/boards')[1]);
    expect('size stored in bytes', 200, request('anon', '/boards.json'), '"max_filesize":2097152');
    expect('password page', 200, request('admin', '/admin/password'), 'Current password');
    $change = ['do' => 'password', 'current' => 'long-password-1', 'new' => 'long-password-2', 'again' => 'long-password-2'];
    expect('wrong current password refused', 403, request('admin', '/admin/action', ['current' => 'nope'] + $change + ['token' => token('admin')]));
    expect('password changed', 302, request('admin', '/admin/action', $change + ['token' => token('admin')]));
    expect('this device stays signed in', 200, request('admin', '/admin/bans'));
    expect('other devices are signed out', 403, request('laptop', '/admin/bans'));
    expect('ban lifted', 302, request('admin', '/admin/action', ['do' => 'unban', 'id' => '1', 'token' => token('admin')]));
    expect('own post can be deleted by script', 200, request('self', '/post', ['board' => 'test', 'resto' => '0', 'comment' => 'mine', 'password' => 'zz',
        'file' => new CURLFile(image('png', 50, 50, 201), 'image/png', 's.png')], $json), '"thread"');
    preg_match('/"no":(\d+)/', request('self', '/post', ['board' => 'test', 'resto' => '1', 'comment' => 'bye', 'password' => 'zz'], $json)[1], $own);
    expect('delete answers in JSON', 200, request('self', '/delete', ['board' => 'test', 'ids' => [$own[1]], 'password' => 'zz', 'action' => 'delete'], $json), '"ok":true');
    expect('errors offer a way back', 404, request('anon', '/test/thread/999999', headers: ['Referer: http://127.0.0.1:8099/test/']), 'href="/test/" data-back');
    $db = new PDO("sqlite:$root/data/channel.sqlite");
    $db->prepare('UPDATE staff SET passhash = ? WHERE username = ?')->execute([password_hash('admin', PASSWORD_DEFAULT), 'boss']);
    unset($db);
    expect('weak password signs in', 302, request('weak', '/admin/login', ['username' => 'boss', 'password' => 'admin']));
    expect('weak password is pointed out', 200, request('weak', '/admin'), 'Your password is weak');
    expect('admin signs in again', 302, request('admin', '/admin/login', ['username' => 'boss', 'password' => 'admin']));

    expect('logout', 302, request('admin', '/admin/logout', ['token' => token('admin')]));
    expect('logged out', 403, request('admin', '/admin/bans'));

    same('', trim(implode("\n", preg_grep('/PHP (Warning|Fatal|Notice|Deprecated|Parse)/', file($log)))));
    echo "all web checks passed\n";
} catch (Throwable $e) {
    $failed = true;
    echo 'FAIL ', $e->getMessage(), "\n";
    echo implode('', array_slice(preg_grep('/PHP |Error|Exception/', file($log)) ?: [], -8));
} finally {
    proc_terminate($server);
    exec('rm -rf ' . escapeshellarg($root));
}
exit($failed ? 1 : 0);
