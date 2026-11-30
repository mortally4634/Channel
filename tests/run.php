<?php
// Minimal test runner: php tests/run.php
// Set CHANNEL_TEST_DSN / _USER / _PASS to run the same tests against MySQL.
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/helpers.php';

$tests = [];
function test(string $name, Closure $body): void
{
    global $tests;
    $tests[$name] = $body;
}

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    require $file;
}

$failed = 0;
foreach ($tests as $name => $body) {
    try {
        $body();
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL  $name\n      " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
echo count($tests) - $failed, ' passed, ', $failed, " failed\n";
exit($failed ? 1 : 0);
