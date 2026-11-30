<?php
declare(strict_types=1);

/** Routes requests for the public pages. Staff pages are in Admin, setup in Installer. */
final class Web
{
    private App $app;
    private View $view;
    private string $base = '/';
    private string $path = '';
    private bool $rewritten = true;

    public function __construct(private string $root)
    {
    }

    public function run(): void
    {
        $this->headers();
        $this->locate();
        try {
            $config = "{$this->root}/data/config.php";
            if (!is_file($config)) {
                if ($this->path !== 'install') {
                    $this->redirect($this->base . ($this->rewritten ? 'install' : 'index.php?/install'));
                    return;
                }
                $wanted = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
                Lang::set(preg_match('/^[a-z]{2}/', $wanted, $m) ? $m[0] : 'en');
                (new Installer($this->root, $this->base, $this->rewritten))->handle();
                return;
            }
            $config = require $config;
            $db = new Db($config['dsn'], $config['db_user'] ?? null, $config['db_password'] ?? null);
            $this->app = new App($db, $config + ['base' => $this->base, 'uploads' => "{$this->root}/public/uploads"]);
            if ($this->app->setting('version') !== App::VERSION) {
                $db->install(); // Brings an older database up to date.
                $this->app->setSetting('version', App::VERSION);
            }
            $cookie = $_COOKIE['channel_lang'] ?? null;
            Lang::set(is_string($cookie) ? $cookie : $this->app->setting('language', 'en'));
            $this->headers($this->app->captcha->active());
            $this->view = new View($this->app, $this->staff());
            $this->maintain();
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->checkOrigin();
            }
            $this->route();
        } catch (UserError $e) {
            $this->fail($e);
        } catch (Throwable $e) {
            error_log('Channel: ' . $e);
            $this->fail(new UserError(__('Something went wrong on the server. Please try again.'), 500));
        }
    }

    /** A third-party verification service is allowed in only while it is selected. */
    private function headers(array $captcha = []): void
    {
        header_remove('X-Powered-By');
        $extra = isset($captcha['origins']) ? ' ' . implode(' ', preg_grep('~^https://[A-Za-z0-9.*-]+(:\d+)?$~', $captcha['origins'])) : '';
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:$extra; media-src 'self' blob:; "
            . "script-src 'self'$extra; frame-src 'self'$extra; connect-src 'self'$extra; "
            . "style-src 'self' 'unsafe-inline'$extra; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: ' . ($extra === '' ? 'same-origin' : 'strict-origin-when-cross-origin'));
    }

    /** Works out where Channel is installed and which page was asked for. */
    private function locate(): void
    {
        $uri = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
        $base = str_ends_with($script, '/index.php') ? substr($script, 0, -strlen('index.php')) : '/';
        // A root-level rewrite into public/ hides that folder from visitors.
        if (str_ends_with($base, '/public/') && !str_starts_with($uri, $base)) {
            $base = substr($base, 0, -strlen('public/'));
        }
        $this->base = $base;
        $query = $_SERVER['QUERY_STRING'] ?? '';
        if (str_starts_with($query, '/') || str_starts_with($query, '%2F')) {
            $this->rewritten = false;
            $this->path = ltrim(rawurldecode(explode('&', $query)[0]), '/');
        } else {
            $path = str_starts_with($uri, $base) ? substr($uri, strlen($base)) : ltrim($uri, '/');
            $this->path = $path === 'index.php' ? '' : $path;
        }
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        session_name('channel_session');
        session_set_cookie_params(['path' => $this->base, 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        session_start();
    }

    private function staff(): ?array
    {
        if (!isset($_COOKIE['channel_session'])) {
            return null;
        }
        $this->startSession();
        $staff = isset($_SESSION['staff']) ? $this->app->mod->staffById($_SESSION['staff']) : null;
        return $staff && hash_equals(Mod::fingerprint($staff), $_SESSION['auth'] ?? '') ? $staff : null;
    }

    private function checkOrigin(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $foreign = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site';
        if ($origin !== null) {
            $parts = parse_url($origin);
            $host = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $foreign = $foreign || strcasecmp($host, $_SERVER['HTTP_HOST'] ?? '') !== 0;
        }
        if ($foreign) {
            throw new UserError(__('That request came from another site and was refused.'), 403);
        }
    }

    private function maintain(): void
    {
        if (time() - (int) $this->app->setting('last_maintain', '0') >= 60) {
            $this->app->setSetting('last_maintain', (string) time());
            $this->app->boards->maintain();
        }
    }

    private function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    private function input(string $key): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private function needPost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            throw new UserError(__('That page only accepts form submissions.'), 405);
        }
    }

    private function redirect(string $to): void
    {
        header("Location: $to", true, 302);
    }

    private function json(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || str_ends_with($this->path, '.json');
    }

    private function fail(UserError $e): void
    {
        if ($this->wantsJson()) {
            $this->json(['error' => $e->getMessage(), 'banned' => $e instanceof Banned], $e->status);
            return;
        }
        http_response_code($e->status);
        if (isset($this->view)) {
            $link = $e instanceof Banned ? [$this->app->url('banned'), __('See the details')] : null;
            echo $this->view->message($e->getMessage(), $link, $this->previous());
        } else {
            echo '<!doctype html><meta charset="utf-8"><title>Error</title><p>' . Format::e($e->getMessage());
        }
    }

    private function route(): void
    {
        $path = $this->path;
        $boards = $this->app->boards;
        match (true) {
            $path === '' => print $this->view->home(),
            $path === 'rules', $path === 'faq' => print $this->view->text($path),
            $path === 'boards.json' => $this->json(Api::boards($this->app)),
            preg_match('~^language/([A-Za-z-]{2,5})$~', $path, $l) === 1 => $this->language($l[1]),
            $path === 'captcha' => $this->captcha(),
            $path === 'post' => $this->submit(),
            $path === 'delete' => $this->delete(),
            $path === 'banned' => $this->banned(),
            $path === 'admin', str_starts_with($path, 'admin/') => $this->admin(),
            preg_match('~^report/([a-z0-9]+)/(\d{1,12})$~', $path, $m) === 1 => $this->report($m[1], (int) $m[2]),
            preg_match('~^([a-z0-9]{1,10})(/.*)?$~', $path, $m) === 1 => $this->board($boards->require($m[1]), $m[2] ?? null),
            default => throw new UserError(__('That page does not exist.'), 404),
        };
    }

    private function board(array $board, ?string $rest): void
    {
        $id = $board['id'];
        if ($rest === null) {
            $this->redirect($this->app->url("$id/"));
        } elseif ($rest === '/catalog') {
            echo $this->view->catalog($board);
        } elseif ($rest === '/archive') {
            echo $this->view->archive($board);
        } elseif ($rest === '/catalog.json') {
            $this->json(Api::catalog($this->app, $id));
        } elseif (preg_match('~^/thread/(\d{1,12})(\.json)?$~', $rest, $m)) {
            if (isset($m[2])) {
                $this->cached(Api::thread($this->app, $id, (int) $m[1]));
            } else {
                $thread = $this->app->boards->thread($id, (int) $m[1]);
                if ($thread) {
                    echo $this->view->thread($board, $thread, $this->password());
                } elseif ($moved = $this->app->boards->movedTo($id, (int) $m[1])) {
                    $this->redirect($this->app->boards->link(...$moved) ?? $this->app->url("{$moved[0]}/"));
                } else {
                    throw new UserError(__('That thread does not exist.'), 404);
                }
            }
        } elseif (preg_match('~^/(\d{0,4})$~', $rest, $m)) {
            echo $this->view->board($board, $this->app->boards->index($board, $m[1] === '' ? 1 : (int) $m[1]), $this->password());
        } else {
            throw new UserError(__('That page does not exist.'), 404);
        }
    }

    private function cached(array $data): void
    {
        $tag = '"' . md5(json_encode($data)) . '"';
        header("ETag: $tag");
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $tag) {
            http_response_code(304);
            return;
        }
        $this->json($data);
    }

    /** The visitor's remembered deletion password, created on first use. */
    private function password(): string
    {
        $password = $_COOKIE['channel_password'] ?? '';
        if (!is_string($password) || !preg_match('/^.{1,64}$/u', $password)) {
            $password = bin2hex(random_bytes(6));
            $this->remember($password);
        }
        return $password;
    }

    private function remember(string $password): void
    {
        setcookie('channel_password', $password, ['expires' => time() + 31536000, 'path' => $this->base, 'samesite' => 'Lax']);
    }

    private function captcha(): void
    {
        $this->startSession();
        Captcha::send();
    }

    private function submit(): void
    {
        $this->needPost();
        if (!$_POST) {
            throw new UserError(__('Nothing was received. The upload may be larger than the server allows.'), 413);
        }
        $boardId = $this->input('board');
        $board = $this->app->boards->require($boardId);
        $staff = $this->view->staff;
        $this->app->mod->enforceBan($this->ip(), $boardId);
        if ($board['captcha'] && !$this->app->mod->can($staff, 'delete', $boardId)) {
            $this->startSession();
            if (!$this->app->captcha->verify($_POST, $this->ip())) {
                throw new UserError(__('Verification failed. Please try again.'));
            }
        }

        $file = null;
        $upload = $_FILES['file'] ?? null;
        $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new UserError(__('File is larger than the server allows.'), 413);
        }
        if ($error === UPLOAD_ERR_OK && is_string($upload['tmp_name']) && is_uploaded_file($upload['tmp_name'])) {
            $file = ['path' => $upload['tmp_name'], 'name' => $upload['name']];
        } elseif ($error !== UPLOAD_ERR_NO_FILE) {
            throw new UserError(__('The file did not upload properly. Please try again.'));
        }

        $resto = (int) $this->input('resto');
        [$thread, $no] = $this->app->posting->create($boardId, $resto > 0 ? $resto : null, $_POST, $file, $this->ip(), $staff, $this->countryHeader());
        $password = $this->input('password');
        if ($password !== '' && strlen($password) <= 64) {
            $this->remember($password);
        }
        if ($this->wantsJson()) {
            $this->json(['thread' => $thread, 'no' => $no]);
        } else {
            $this->redirect($this->app->url("$boardId/thread/$thread") . "#p$no");
        }
    }

    /** The country reported by a proxy, only if an admin named the header to trust. */
    private function countryHeader(): string
    {
        $header = $this->app->setting('country_header');
        $value = $header === '' ? '' : ($_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $header))] ?? '');
        return is_string($value) ? $value : '';
    }

    /** Remembers a visitor's language and returns them to the page they were on. */
    private function language(string $code): void
    {
        if (isset(Lang::available()[$code])) {
            setcookie('channel_lang', $code, ['expires' => time() + 31536000, 'path' => $this->base, 'samesite' => 'Lax']);
        }
        $this->redirect($this->previous() ?? $this->base);
    }

    /** The page the visitor came from, only ever as a path on this site. */
    private function previous(): ?string
    {
        $back = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $path = (string) parse_url($back, PHP_URL_PATH);
        $query = (string) parse_url($back, PHP_URL_QUERY);
        $safe = str_starts_with($path, $this->base) && !str_starts_with($path, '//') && !str_contains($path . $query, '\\');
        return $safe ? $path . (str_starts_with($query, '/') ? "?$query" : '') : null;
    }

    private function delete(): void
    {
        $this->needPost();
        $board = $this->app->boards->require($this->input('board'))['id'];
        $ids = array_slice(array_filter(array_map('intval', array_filter((array) ($_POST['ids'] ?? []), 'is_scalar'))), 0, 50);
        if (!$ids) {
            throw new UserError(__('Tick the box beside a post first.'));
        }
        if ($this->input('action') === 'report') {
            $this->redirect($this->app->url("report/$board/{$ids[0]}"));
            return;
        }
        $fileOnly = $this->input('file_only') !== '';
        $staff = $this->view->staff;
        // Staff with a valid token delete directly. Everyone else needs the post's password.
        $asStaff = $this->app->mod->can($staff, 'delete', $board) && hash_equals($_SESSION['token'] ?? '', $this->input('token'))
            && $this->input('token') !== '';
        foreach ($ids as $no) {
            if (!$this->app->boards->post($board, $no)) {
                continue; // Already removed along with its thread.
            }
            if ($asStaff) {
                $this->app->mod->delete($staff, $board, $no, $fileOnly);
            } else {
                $this->app->posting->deleteOwn($board, $no, $this->input('password'), $fileOnly);
            }
        }
        if ($this->wantsJson()) {
            $this->json(['ok' => true]);
        } else {
            $this->redirect($this->app->url("$board/"));
        }
    }

    private function report(string $board, int $no): void
    {
        $this->app->boards->require($board);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->app->mod->report($board, $no, $this->input('reason'), $this->ip());
            echo $this->view->message(__('Report sent. Thank you.'), [$this->app->url("$board/"), __('Back to /{board}/', ['board' => $board])]);
            return;
        }
        $this->app->boards->post($board, $no) ?? throw new UserError(__('That post does not exist.'), 404);
        echo $this->view->report($board, $no);
    }

    private function banned(): void
    {
        $note = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['understood'])) {
                $this->app->mod->acknowledge($this->ip());
                $note = __('Thank you. You can post again.');
            } else {
                $this->app->mod->appeal((int) $this->input('id'), $this->ip(), $this->input('appeal'));
                $note = __('Your appeal has been sent.');
            }
        }
        echo $this->view->banned($this->app->mod->activeBans($this->ip()), $note);
    }

    private function admin(): void
    {
        $this->startSession();
        (new Admin($this->app, $this->view))->handle(substr($this->path, strlen('admin/')) ?: '', $this->ip());
    }
}
