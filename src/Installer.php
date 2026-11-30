<?php
declare(strict_types=1);

/** First-run setup. Only reachable until data/config.php exists. */
final class Installer
{
    private const SAMPLES = [
        ['gen', 'General', 'Community', []],
        ['art', 'Artwork', 'Creative', ['drawing' => true]],
        ['mu', 'Music', 'Interests', []],
        ['tech', 'Technology', 'Interests', ['math' => true]],
        ['b', 'Random', 'Other', ['nsfw' => true]],
    ];

    public function __construct(private string $root, private string $base, private bool $rewrite)
    {
    }

    public function handle(): void
    {
        $data = "{$this->root}/data";
        $uploads = "{$this->root}/public/uploads";
        $problems = $this->problems($data, $uploads);
        $keyFile = "$data/setup-key.txt";
        if (!$problems && !is_file($keyFile)) {
            file_put_contents($keyFile, bin2hex(random_bytes(12)) . "\n", LOCK_EX);
        }
        $error = '';
        if (!$problems && $_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->install($data, $uploads, $keyFile);
                header('Location: ' . $this->base . ($this->rewrite ? 'admin' : 'index.php?/admin'), true, 302);
                return;
            } catch (UserError $e) {
                $error = $e->getMessage();
                http_response_code($e->status);
            } catch (PDOException $e) {
                $error = __('Could not use that database:') . ' ' . $e->getMessage();
                http_response_code(400);
            }
        }
        $this->form($problems, $error);
    }

    private function problems(string $data, string $uploads): array
    {
        $problems = [];
        if (PHP_VERSION_ID < 80200) {
            $problems[] = __('PHP 8.2 or newer is needed.');
        }
        foreach (['pdo', 'gd', 'mbstring', 'fileinfo'] as $extension) {
            if (!extension_loaded($extension)) {
                $problems[] = __('The PHP extension {name} is missing.', ['name' => $extension]);
            }
        }
        if (!extension_loaded('pdo_sqlite') && !extension_loaded('pdo_mysql')) {
            $problems[] = __('A database driver is missing: pdo_sqlite or pdo_mysql.');
        }
        foreach ([$data, $uploads] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_writable($dir)) {
                $problems[] = __('The folder {name} must be writable by the web server.', ['name' => $dir]);
            }
        }
        return $problems;
    }

    private function install(string $data, string $uploads, string $keyFile): void
    {
        $get = fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        if (!hash_equals(trim((string) file_get_contents($keyFile)), $get('key'))) {
            throw new UserError(__('The setup key is wrong. Open data/setup-key.txt and copy it.'), 403);
        }
        $config = ['secret' => bin2hex(random_bytes(32)), 'rewrite' => $this->rewrite, 'ip_days' => 30];
        if ($get('database') === 'mysql') {
            foreach (['db_host', 'db_name'] as $key) {
                if (!preg_match('/^[A-Za-z0-9_.:-]+$/', $get($key))) {
                    throw new UserError(__('Enter the database host and name.'));
                }
            }
            $config['dsn'] = "mysql:host={$get('db_host')};dbname={$get('db_name')};charset=utf8mb4";
            $config['db_user'] = $get('db_user');
            $config['db_password'] = $_POST['db_password'] ?? '';
        } else {
            $config['dsn'] = "sqlite:$data/channel.sqlite";
        }
        $db = new Db($config['dsn'], $config['db_user'] ?? null, $config['db_password'] ?? null);
        $db->install();
        $app = new App($db, $config + ['uploads' => $uploads]);
        $app->mod->saveStaff($get('username'), (string) ($_POST['password'] ?? ''), 'admin', '*');
        $app->setSetting('site', mb_substr($get('site'), 0, 60) ?: 'Channel');
        $app->setSetting('language', Lang::current());
        if ($get('samples') !== '') {
            foreach (self::SAMPLES as [$id, $title, $category, $settings]) {
                $app->boards->save($id, ['title' => $title, 'category' => $category], $settings);
            }
        }
        $written = file_put_contents("$data/config.php", "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX);
        if ($written === false) {
            throw new UserError(__('Could not write data/config.php.'), 500);
        }
        unlink($keyFile);
    }

    private function form(array $problems, string $error): void
    {
        $e = Format::e(...);
        $value = fn (string $key, string $default = '') => $e(is_string($_POST[$key] ?? null) ? $_POST[$key] : $default);
        $css = $e($this->base . 'css/channel.css');
        $title = $e(__('Set up Channel'));
        echo '<!doctype html><html lang="' . Lang::current() . '" data-theme="peach"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo "<title>$title</title><link rel=\"stylesheet\" href=\"$css\"><body class=\"plain\"><div class=\"box narrow\"><h2>$title</h2><div class=\"boxcontent\">";
        if ($problems) {
            echo '<p>' . $e(__('Fix these first, then reload this page:')) . '</p><ul>';
            foreach ($problems as $problem) {
                echo '<li>' . $e($problem) . '</li>';
            }
            echo '</ul></div></div>';
            return;
        }
        if ($error !== '') {
            echo '<p class="error" role="alert">' . $e($error) . '</p>';
        }
        $action = $e($this->base . ($this->rewrite ? 'install' : 'index.php?/install'));
        $field = fn (string $label, string $input, string $help = '') => "<label>$label $input" . ($help !== '' ? "<small>$help</small>" : '') . '</label>';
        echo "<form method=\"post\" action=\"$action\" class=\"stack\">"
            . $field($e(__('Setup key')), '<input name="key" required autocomplete="off">', $e(__('Open the file data/setup-key.txt on your server and paste what is inside.')))
            . $field($e(__('Site name')), "<input name=\"site\" value=\"{$value('site', 'Channel')}\" maxlength=\"60\">")
            . $field($e(__('Admin username')), "<input name=\"username\" value=\"{$value('username', 'admin')}\" required>")
            . $field($e(__('Admin password')), '<input name="password" type="password" minlength="10" required autocomplete="new-password">', $e(__('At least 10 characters.')))
            . $field($e(__('Database')), '<select name="database"><option value="sqlite">' . $e(__('SQLite (nothing to set up)')) . '</option><option value="mysql">MySQL / MariaDB</option></select>')
            . '<fieldset><legend>' . $e(__('Only for MySQL')) . '</legend>'
            . $field($e(__('Host')), "<input name=\"db_host\" value=\"{$value('db_host', 'localhost')}\">")
            . $field($e(__('Database name')), "<input name=\"db_name\" value=\"{$value('db_name')}\">")
            . $field($e(__('User')), "<input name=\"db_user\" value=\"{$value('db_user')}\">")
            . $field($e(__('Password')), '<input name="db_password" type="password">')
            . '</fieldset><label class="check"><input type="checkbox" name="samples" value="1" checked> ' . $e(__('Create some starter boards')) . '</label>'
            . '<button>' . $e(__('Install')) . '</button></form></div></div>';
    }
}
