<?php
declare(strict_types=1);

function staff(App $app, string $role, string $boards = '*'): array
{
    $name = $role . bin2hex(random_bytes(3));
    $app->mod->saveStaff($name, 'long-password-1', $role, $boards);
    return $app->mod->login($name, 'long-password-1', '10.9.9.9');
}

test('mod: login checks the password and throttles guessing', function () {
    $app = site();
    $app->mod->saveStaff('boss', 'long-password-1', 'admin', '*');
    same('admin', $app->mod->login('boss', 'long-password-1', '10.0.0.5')['role']);
    for ($i = 0; $i < 5; $i++) {
        refused('wrong', fn () => $app->mod->login('boss', 'nope', '10.0.0.6'));
    }
    refused('too many', fn () => $app->mod->login('boss', 'long-password-1', '10.0.0.6'));
});

test('mod: short staff passwords are refused', function () {
    $app = site();
    refused('password', fn () => $app->mod->saveStaff('a', 'short', 'admin', '*'));
});

test('mod: each role is limited to its powers and boards', function () {
    $app = site();
    $janitor = staff($app, 'janitor', 't');
    $mod = staff($app, 'mod');
    $admin = staff($app, 'admin');
    same(true, $app->mod->can($janitor, 'delete', 't'));
    same(false, $app->mod->can($janitor, 'delete', 'g'));
    same(false, $app->mod->can($janitor, 'ban', 't'));
    same(false, $app->mod->can($janitor, 'ip', 't'));
    same(true, $app->mod->can($mod, 'ban', 't'));
    same(false, $app->mod->can($mod, 'manage'));
    same(true, $app->mod->can($admin, 'manage'));
    same(false, $app->mod->can(null, 'delete', 't'));
    refused('permission', fn () => $app->mod->ban($janitor, '10.0.0.1', null, 'x', null));
});

test('mod: a ban blocks posting on its board until it expires', function () {
    $app = site();
    $mod = staff($app, 'mod');
    $app->mod->ban($mod, '10.0.0.1', 't', 'spam', time() + 60);
    refused('banned', fn () => post($app, null));
    $app->db->run('UPDATE bans SET expires = ?', [time() - 1]);
    post($app, null);
});

test('mod: range bans cover addresses in the range, v4 and v6', function () {
    $app = site();
    $mod = staff($app, 'mod');
    $app->mod->ban($mod, '10.1.0.0/16', null, 'range', null);
    $app->mod->ban($mod, '2001:db8::/32', null, 'range', null);
    same(true, $app->mod->activeBan('10.1.200.3', 't') !== null);
    same(true, $app->mod->activeBan('2001:db8:1::9', 't') !== null);
    same(null, $app->mod->activeBan('10.2.0.1', 't'));
    refused('address', fn () => $app->mod->ban($mod, 'garbage', null, 'x', null));
    refused('range', fn () => $app->mod->ban($mod, '0.0.0.0/0', null, 'x', null));
});

test('mod: a warning is shown once and does not block afterwards', function () {
    $app = site();
    $mod = staff($app, 'mod');
    $app->mod->ban($mod, '10.0.0.1', null, 'behave', null, true);
    refused('warn', fn () => post($app, null));
    $app->mod->acknowledge('10.0.0.1');
    post($app, null);
});

test('mod: reports queue up once per address and clear on delete', function () {
    $app = site();
    [$t] = post($app, null);
    $app->mod->report('t', $t, 'Spam', '10.0.0.3');
    $app->mod->report('t', $t, 'Spam', '10.0.0.3');
    $mod = staff($app, 'mod');
    same(1, count($app->mod->reports($mod)));
    $app->mod->delete($mod, 't', $t, false);
    same([], $app->mod->reports($mod));
});

test('mod: staff delete is logged', function () {
    $app = site();
    [$t] = post($app, null);
    $janitor = staff($app, 'janitor', 't');
    $app->mod->delete($janitor, 't', $t, false);
    contains('delete', $app->mod->log()[0]['action']);
    same($janitor['username'], $app->mod->log()[0]['staff']);
});

test('mod: removing and blocking a file stops it being posted again', function () {
    $app = site();
    $path = image('png', 50, 50, 7);
    [$t] = post($app, null, [], upload($path));
    $app->mod->blockFile(staff($app, 'mod'), 't', $t);
    refused('not allowed', fn () => post($app, null, [], upload($path)));
});

test('mod: word filters replace, reject and ban', function () {
    $app = site();
    $admin = staff($app, 'admin');
    $app->mod->addFilter($admin, 'heck', 'replace', 'gosh');
    $app->mod->addFilter($admin, 'buy pills', 'reject', '');
    $app->mod->addFilter($admin, 'evil-link', 'ban', '');
    [$t] = post($app, null, ['comment' => 'HECK no']);
    same('gosh no', $app->boards->thread('t', $t)['posts'][0]['comment']);
    refused('filter', fn () => post($app, $t, ['comment' => 'Buy Pills now']));
    refused('banned', fn () => post($app, $t, ['comment' => 'evil-link']));
    refused('banned', fn () => post($app, $t));
});

test('mod: poster addresses are erased after the retention period', function () {
    $app = site();
    post($app, null);
    $app->boards->maintain(time() + 31 * 86400);
    same('', $app->db->one('SELECT ip FROM posts')['ip']);
});

test('api: the public feed never carries private data', function () {
    $app = site();
    [$t] = post($app, null, ['password' => 'zzz']);
    $json = json_encode(Api::thread($app, 't', $t));
    foreach (['10.0.0.1', 'delpass', '"ip"', 'hash'] as $private) {
        lacks($private, $json);
    }
    same($t, Api::thread($app, 't', $t)['posts'][0]['no']);
});
