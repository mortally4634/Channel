<?php
declare(strict_types=1);

/** A site using a third-party service whose replies are supplied by the test. */
ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'); // The unreachable-service test logs on purpose.

function captchaSite(string $provider, ?array $reply, array &$sent = []): App
{
    $app = site();
    $app = new App($app->db, ['http' => function (string $url, array $fields) use ($reply, &$sent): ?string {
        $sent = [$url, $fields];
        return $reply === null ? null : json_encode($reply);
    }] + $app->config);
    $app->captcha->configure($provider, 'site-key', 'secret-key');
    return $app;
}

test('captcha: the built-in check is the default', function () {
    same('builtin', site()->captcha->active()['id']);
});

test('captcha: the three common services are available', function () {
    $ids = array_keys(site()->captcha->providers());
    same([], array_diff(['builtin', 'turnstile', 'hcaptcha', 'recaptcha'], $ids));
});

test('captcha: a service token is verified with the secret and address', function () {
    $sent = [];
    $app = captchaSite('turnstile', ['success' => true], $sent);
    same(true, $app->captcha->verify(['cf-turnstile-response' => 'tok'], '1.2.3.4'));
    contains('challenges.cloudflare.com', $sent[0]);
    same(['secret-key', 'tok', '1.2.3.4'], [$sent[1]['secret'], $sent[1]['response'], $sent[1]['remoteip']]);
});

test('captcha: refusal, a missing token and an unreachable service all block', function () {
    same(false, captchaSite('hcaptcha', ['success' => false])->captcha->verify(['h-captcha-response' => 't'], '1.1.1.1'));
    same(false, captchaSite('hcaptcha', ['success' => true])->captcha->verify([], '1.1.1.1'));
    same(false, captchaSite('hcaptcha', ['success' => true])->captcha->verify(['h-captcha-response' => ['x']], '1.1.1.1'));
    $down = captchaSite('recaptcha', null);
    refused('unavailable', fn () => $down->captcha->verify(['g-recaptcha-response' => 't'], '1.1.1.1'));
});

test('captcha: a service cannot be selected without both keys', function () {
    refused('key', fn () => site()->captcha->configure('turnstile', '', ''));
    refused('unknown', fn () => site()->captcha->configure('nope', 'a', 'b'));
});

test('captcha: a dropped-in file adds a service', function () {
    $dir = sys_get_temp_dir() . '/captcha-' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("$dir/mine.php", "<?php return ['name' => 'Mine', 'script' => 'https://c.example/api.js', 'object' => 'mine',
        'field' => 'mine-token', 'verify' => 'https://c.example/verify', 'origins' => ['https://c.example']];");
    file_put_contents("$dir/broken.php", "<?php return ['name' => 'No fields'];");
    $app = new App(site()->db, ['captcha_dir' => $dir] + site()->config);
    $providers = $app->captcha->providers();
    same('Mine', $providers['mine']['name']);
    same(false, isset($providers['broken']));
});
