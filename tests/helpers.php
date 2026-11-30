<?php
declare(strict_types=1);

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function contains(string $needle, string $haystack): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException("missing " . var_export($needle, true) . " in " . var_export($haystack, true));
    }
}

function lacks(string $needle, string $haystack): void
{
    if (str_contains($haystack, $needle)) {
        throw new RuntimeException("unexpected " . var_export($needle, true) . " in " . var_export($haystack, true));
    }
}

/** Asserts that $body throws a UserError whose message mentions $fragment. */
function refused(string $fragment, Closure $body): void
{
    try {
        $body();
    } catch (UserError $e) {
        contains(strtolower($fragment), strtolower($e->getMessage()));
        return;
    }
    throw new RuntimeException("expected refusal mentioning '$fragment'");
}

/** A fresh, empty installation in a temporary directory with one board, /t/. */
function site(array $boardSettings = []): App
{
    $dir = sys_get_temp_dir() . '/channel-test-' . bin2hex(random_bytes(6));
    mkdir("$dir/uploads", 0777, true);
    $db = new Db(
        getenv('CHANNEL_TEST_DSN') ?: "sqlite:$dir/test.sqlite",
        getenv('CHANNEL_TEST_USER') ?: null,
        getenv('CHANNEL_TEST_PASS') ?: null
    );
    foreach (Db::TABLES as $table) {
        $db->run("DROP TABLE IF EXISTS $table");
    }
    $db->install();
    $app = new App($db, ['uploads' => "$dir/uploads", 'secret' => 'test-secret']);
    $app->boards->save('t', ['title' => 'Test', 'category' => 'Misc'], $boardSettings + [
        'thread_cooldown' => 0, 'reply_cooldown' => 0, 'captcha' => false,
    ]);
    return $app;
}

/** Path to a new image file. Different $shade values give different file hashes. */
function image(string $type = 'png', int $w = 400, int $h = 300, int $shade = 100): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, $shade, 80, 160));
    $path = tempnam(sys_get_temp_dir(), 'img');
    ('image' . $type)($img, $path);
    return $path;
}

function upload(string $path, string $name = 'pic.png'): array
{
    return ['path' => $path, 'name' => $name];
}

/** Posts as an ordinary visitor and returns [thread, no]. */
function post(App $app, ?int $thread, array $input = [], ?array $file = null, string $ip = '10.0.0.1', ?array $staff = null): array
{
    if ($thread === null && $file === null) {
        static $shade = 0;
        $file = upload(image('png', 200, 200, ++$shade % 255));
    }
    return $app->posting->create('t', $thread, $input + ['comment' => 'hello', 'password' => 'pw'], $file, $ip, $staff);
}
