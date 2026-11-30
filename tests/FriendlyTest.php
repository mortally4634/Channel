<?php
declare(strict_types=1);

test('friendly: thread excerpts say "formula" instead of showing raw LaTeX', function () {
    $app = site(['math' => true]);
    post($app, null, ['comment' => "Look [math]\\sum x[/math] and [eqn]\\frac{1}{2}[/eqn]"]);
    $html = (new View($app, null))->catalog($app->boards->get('t'));
    contains('Look [formula] and [formula]', $html);
    lacks('\\sum', $html);
});

test('friendly: deleting asks for confirmation', function () {
    $app = site();
    post($app, null);
    $html = (new View($app, null))->board($app->boards->get('t'), $app->boards->index($app->boards->get('t'), 1), 'pw');
    contains('value="delete" data-confirm="This cannot be undone. Continue?"', $html);
});

test('friendly: staff change their own password with the current one', function () {
    $app = site();
    $staff = staff($app, 'janitor', 't');
    refused('current password', fn () => $app->mod->changePassword($staff, 'wrong', 'another-long-one', 'another-long-one'));
    refused('match', fn () => $app->mod->changePassword($staff, 'long-password-1', 'another-long-one', 'different-long-one'));
    refused('10 characters', fn () => $app->mod->changePassword($staff, 'long-password-1', 'short', 'short'));
    $before = Mod::fingerprint($staff);
    $app->mod->changePassword($staff, 'long-password-1', 'another-long-one', 'another-long-one');
    $after = $app->mod->login($staff['username'], 'another-long-one', '10.8.8.8');
    same([$staff['role'], $staff['boards']], [$after['role'], $after['boards']]);
    same(false, Mod::fingerprint($after) === $before);
});

test('friendly: the setup checklist shrinks as the owner works through it', function () {
    $app = site();
    $admin = staff($app, 'admin');
    same(['site', 'rules', 'staff'], array_keys(array_filter($app->mod->todo(), fn ($done) => !$done)));
    $app->setSetting('site', 'My board');
    $app->setSetting('rules', 'Be kind.');
    staff($app, 'janitor');
    same([], array_keys(array_filter($app->mod->todo(), fn ($done) => !$done)));
});
