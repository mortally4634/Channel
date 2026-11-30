<?php
// Optional: run from cron (for example every 10 minutes) so expiry happens even when the site is quiet.
//   */10 * * * * php /var/www/channel/cron.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/src/bootstrap.php';
$config = require __DIR__ . '/data/config.php';
$db = new Db($config['dsn'], $config['db_user'] ?? null, $config['db_password'] ?? null);
(new App($db, $config + ['uploads' => __DIR__ . '/public/uploads']))->boards->maintain();
