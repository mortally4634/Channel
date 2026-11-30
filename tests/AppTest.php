<?php
declare(strict_types=1);

test('app: link prefix follows the rewrite setting', function () {
    $app = site();
    same('/', $app->prefix());
    $plain = new App($app->db, ['rewrite' => false, 'base' => '/sub/'] + $app->config);
    same('/sub/index.php?/', $plain->prefix());
});

test('app: boards are grouped by category with Other last', function () {
    $app = site();
    $app->boards->save('a', ['title' => 'A', 'category' => 'Other']);
    $app->boards->save('z', ['title' => 'Z', 'category' => 'Art']);
    same(['z', 't', 'a'], array_column($app->boards->all(), 'id'));
});
