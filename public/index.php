<?php
declare(strict_types=1);

// PHP's built-in server: let it serve real files itself.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require __DIR__ . '/../src/bootstrap.php';

(new Web(dirname(__DIR__)))->run();
