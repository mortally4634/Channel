<?php
// Copies a board from another engine. Run with no arguments for help.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/src/bootstrap.php';

$usage = <<<'TEXT'
Copy one board from another imageboard engine into an empty Channel board.

  php import.php vichan --source=DSN --files=DIR --board=NAME [--as=NAME] [--prefix=P]
  php import.php tinyib --source=DSN --files=DIR --board=NAME --table=TABLE [--as=NAME]

  --source   The old database, e.g. "mysql:host=localhost;dbname=vichan;charset=utf8mb4"
             or "sqlite:/path/to/tinyib.db"
  --user     Database user. The password is read from the IMPORT_DB_PASSWORD
             environment variable.
  --files    vichan: the install folder (it contains <board>/src/).
             TinyIB: the board folder (it contains src/).
  --board    Board name in the old engine.
  --as       Board name in Channel (default: the same).
  --prefix   vichan table prefix, if you set one.
  --table    TinyIB posts table, usually <board>_posts or posts.

Back up Channel first. Run as the web server's user so it owns the new files.

TEXT;

$engine = $argv[1] ?? '';
$options = [];
foreach (array_slice($argv, 2) as $argument) {
    if (preg_match('/^--([a-z]+)=(.*)$/s', $argument, $m)) {
        $options[$m[1]] = $m[2];
    }
}
$missing = array_diff(['source', 'files', 'board'], array_keys($options));
if (!in_array($engine, ['vichan', 'tinyib'], true) || $missing || ($engine === 'tinyib' && !isset($options['table']))) {
    fwrite(STDERR, $usage);
    exit(2);
}
if (!is_file(__DIR__ . '/data/config.php')) {
    fwrite(STDERR, "Finish Channel's setup page first.\n");
    exit(1);
}
if (str_starts_with($options['source'], 'sqlite:') && !is_file(substr($options['source'], 7))) {
    fwrite(STDERR, "That database file does not exist.\n");
    exit(1);
}

try {
    $config = require __DIR__ . '/data/config.php';
    $db = new Db($config['dsn'], $config['db_user'] ?? null, $config['db_password'] ?? null);
    $db->install();
    $app = new App($db, $config + ['uploads' => __DIR__ . '/public/uploads']);
    $source = new Db($options['source'], $options['user'] ?? null, getenv('IMPORT_DB_PASSWORD') ?: null);
    $importer = $engine === 'vichan'
        ? new VichanImporter($app, $source, $options['files'], $options['prefix'] ?? '')
        : new TinyIbImporter($app, $source, $options['files'], $options['table']);
    $report = $importer->run($options['board'], $options['as'] ?? $options['board']);
} catch (UserError | PDOException $e) {
    fwrite(STDERR, 'Import failed: ' . $e->getMessage() . "\nNothing was changed.\n");
    exit(1);
}
foreach ($report['skipped'] as $line) {
    echo "skipped $line\n";
}
echo "Imported {$report['threads']} threads, {$report['posts']} posts and {$report['files']} files.\n";
