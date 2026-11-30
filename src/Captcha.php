<?php
declare(strict_types=1);

/**
 * The verification step for visitors: the built-in image code, or a third-party
 * service. To add a service, put a file in the captcha/ folder; see captcha/README.md.
 */
final class Captcha
{
    private const LETTERS = 'ACDEFHJKLMNPRTUVWXY34679';
    private const REQUIRED = ['name', 'script', 'object', 'field', 'verify', 'origins'];

    private const SERVICES = [
        'turnstile' => [
            'name' => 'Cloudflare Turnstile',
            'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
            'object' => 'turnstile',
            'field' => 'cf-turnstile-response',
            'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            'origins' => ['https://challenges.cloudflare.com'],
            'keys' => 'https://dash.cloudflare.com/?to=/:account/turnstile',
        ],
        'hcaptcha' => [
            'name' => 'hCaptcha',
            'script' => 'https://js.hcaptcha.com/1/api.js?render=explicit',
            'object' => 'hcaptcha',
            'field' => 'h-captcha-response',
            'verify' => 'https://api.hcaptcha.com/siteverify',
            'origins' => ['https://hcaptcha.com', 'https://*.hcaptcha.com'],
            'keys' => 'https://dashboard.hcaptcha.com/',
        ],
        'recaptcha' => [
            'name' => 'Google reCAPTCHA v2',
            'script' => 'https://www.google.com/recaptcha/api.js?render=explicit',
            'object' => 'grecaptcha',
            'field' => 'g-recaptcha-response',
            'verify' => 'https://www.google.com/recaptcha/api/siteverify',
            'origins' => ['https://www.google.com', 'https://www.gstatic.com'],
            'keys' => 'https://www.google.com/recaptcha/admin',
        ],
    ];

    private ?array $providers = null;

    public function __construct(private App $app)
    {
    }

    /** Every available choice, keyed by id. */
    public function providers(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }
        $list = ['builtin' => ['name' => __('Built-in image code')]] + self::SERVICES;
        $dir = $this->app->config['captcha_dir'] ?? dirname(__DIR__) . '/captcha';
        foreach (glob("$dir/*.php") ?: [] as $file) {
            $id = basename($file, '.php');
            $provider = require $file;
            if (preg_match('/^[a-z0-9_-]{1,30}$/', $id) && $id !== 'builtin' && is_array($provider)
                && !array_diff(self::REQUIRED, array_keys($provider))) {
                $list[$id] = $provider;
            }
        }
        foreach ($list as $id => &$provider) {
            $provider['id'] = $id;
        }
        return $this->providers = $list;
    }

    /** The selected provider with its keys. Falls back to the built-in one if incomplete. */
    public function active(): array
    {
        $provider = $this->providers()[$this->app->setting('captcha_provider', 'builtin')] ?? null;
        $site = $this->app->setting('captcha_site_key');
        $secret = $this->app->setting('captcha_secret_key');
        if ($provider === null || $provider['id'] === 'builtin' || $site === '' || $secret === '') {
            return $this->providers()['builtin'];
        }
        return $provider + ['site_key' => $site, 'secret_key' => $secret];
    }

    /** An empty secret keeps the stored one when the provider is unchanged. */
    public function configure(string $id, string $siteKey, string $secretKey): void
    {
        if (!isset($this->providers()[$id])) {
            throw new UserError(__('Unknown verification service.'));
        }
        if ($secretKey === '' && $id === $this->app->setting('captcha_provider')) {
            $secretKey = $this->app->setting('captcha_secret_key');
        }
        if ($id !== 'builtin' && ($siteKey === '' || $secretKey === '')) {
            throw new UserError(__('That service needs both a site key and a secret key.'));
        }
        $this->app->setSetting('captcha_provider', $id);
        $this->app->setSetting('captcha_site_key', $id === 'builtin' ? '' : $siteKey);
        $this->app->setSetting('captcha_secret_key', $id === 'builtin' ? '' : $secretKey);
    }

    /** Checks a submitted form. Anything uncertain counts as a failure. */
    public function verify(array $input, string $ip): bool
    {
        $provider = $this->active();
        $field = $provider['id'] === 'builtin' ? 'captcha' : $provider['field'];
        $token = $input[$field] ?? '';
        if (!is_string($token) || $token === '' || strlen($token) > 10000) {
            return false;
        }
        if ($provider['id'] === 'builtin') {
            return self::checkCode($token);
        }
        $http = $this->app->config['http'] ?? self::request(...);
        $reply = $http($provider['verify'], [
            'secret' => $provider['secret_key'], 'response' => $token, 'remoteip' => $ip, 'sitekey' => $provider['site_key'],
        ]);
        $result = is_string($reply) ? json_decode($reply, true) : null;
        if (!is_array($result)) {
            error_log("Channel: no usable reply from {$provider['verify']}");
            throw new UserError(__('The verification service is unavailable. Please try again shortly.'), 503);
        }
        return ($result['success'] ?? false) === true;
    }

    /** Sends a form and returns the reply body, or null if the service could not be reached. */
    private static function request(string $url, array $fields): ?string
    {
        $body = http_build_query($fields);
        if (function_exists('curl_init')) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8]);
            $reply = curl_exec($curl);
            curl_close($curl);
            return is_string($reply) ? $reply : null;
        }
        $reply = @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => 'Content-Type: application/x-www-form-urlencoded', 'content' => $body,
            'timeout' => 8, 'ignore_errors' => true,
        ]]));
        return $reply === false ? null : $reply;
    }

    /** Draws a new built-in code. Needs an active session. */
    public static function send(): void
    {
        $code = '';
        for ($i = 0; $i < 5; $i++) {
            $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }
        $_SESSION['captcha'] = ['code' => $code, 'expires' => time() + 600];

        $small = imagecreatetruecolor(70, 22);
        imagefill($small, 0, 0, imagecolorallocate($small, 240, 240, 240));
        foreach (str_split($code) as $i => $letter) {
            $ink = imagecolorallocate($small, random_int(0, 100), random_int(0, 100), random_int(0, 100));
            imagestring($small, 5, 5 + $i * 13 + random_int(-2, 2), random_int(0, 6), $letter, $ink);
        }
        $image = imagecreatetruecolor(210, 66);
        imagecopyresampled($image, $small, 0, 0, 0, 0, 210, 66, 70, 22);
        for ($i = 0; $i < 7; $i++) {
            $ink = imagecolorallocate($image, random_int(60, 180), random_int(60, 180), random_int(60, 180));
            imageline($image, random_int(0, 210), random_int(0, 66), random_int(0, 210), random_int(0, 66), $ink);
        }
        header('Content-Type: image/png');
        header('Cache-Control: no-store');
        imagepng($image);
    }

    /** Each built-in code can be tried once. */
    private static function checkCode(string $answer): bool
    {
        $stored = $_SESSION['captcha'] ?? null;
        unset($_SESSION['captcha']);
        return $stored !== null && $stored['expires'] >= time() && hash_equals($stored['code'], strtoupper(trim($answer)));
    }
}
