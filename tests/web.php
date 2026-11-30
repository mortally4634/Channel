<?php
// End-to-end check over HTTP: php tests/web.php
// Installs a throwaway copy of Channel, starts PHP's built-in server and uses it like a browser.
declare(strict_types=1);

require __DIR__ . '/helpers.php';

$root = sys_get_temp_dir() . '/channel-web-' . bin2hex(random_bytes(5));
mkdir($root);
foreach (['src', 'public'] as $dir) {
    exec('cp -r ' . escapeshellarg(__DIR__ . "/../$dir") . ' ' . escapeshellarg("$root/$dir"), result_code: $code);
}
exec('rm -rf ' . escapeshellarg("$root/public/uploads") . '/*');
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
        request('anon', '/post', ['board' => 'gen', 'resto' => '0', 'comment' => 'hi', 'file' => $image], $json), 'verification');

    expect('login page', 200, request('admin', '/admin'), 'Password');
    expect('bad login', 403, request('other', '/admin/login', ['username' => 'boss', 'password' => 'wrong']));
    expect('login', 302, request('admin', '/admin/login', ['username' => 'boss', 'password' => 'long-password-1']));
    expect('report queue', 200, request('admin', '/admin'), 'Reports');
    foreach (['bans', 'boards', 'staff', 'text', 'filters', 'log'] as $page) {
        expect("admin $page page", 200, request('admin', "/admin/$page"));
    }
    $board = ['do' => 'board-save', 'id' => 'test', 'title' => 'Testing', 'category' => 'Misc', 'default_name' => 'Anonymous',
        'per_page' => '15', 'pages' => '10', 'bump_limit' => '300', 'image_limit' => '150', 'max_comment' => '2000',
        'thread_cooldown' => '0', 'reply_cooldown' => '0', 'max_file' => '4194304', 'archive_days' => '3', 'spoilers' => '1'];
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

    expect('sticky', 302, request('admin', '/admin/action', ['do' => 'sticky', 'board' => 'test', 'no' => '1', 'on' => '1', 'token' => token('admin')]));
    expect('ban the poster', 302, request('admin', '/admin/action',
        ['do' => 'ban', 'board' => 'test', 'no' => '1', 'reason' => 'Testing bans', 'days' => '1', 'scope' => 'all', 'token' => token('admin')]));
    expect('banned visitor cannot post', 403, request('anon', '/post', ['board' => 'test', 'resto' => '1', 'comment' => 'x'], $json), 'banned');
    $banned = expect('ban page', 200, request('anon', '/banned'), 'Testing bans', 'appeal');
    preg_match('/name="id" value="(\d+)"/', $banned, $m);
    expect('appeal', 200, request('anon', '/banned', ['id' => $m[1], 'appeal' => 'sorry']), 'appeal');
    expect('appeal reaches staff', 200, request('admin', '/admin/bans'), 'sorry');
    expect('log records actions', 200, request('admin', '/admin/log'), 'ban', 'boss');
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
