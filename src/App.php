<?php
declare(strict_types=1);

/** Wires the services together. */
final class App
{
    /** Raise by 0.0.1 with every change. */
    public const VERSION = '1.0.1';
    public const REPOSITORY = 'https://github.com/mortally4634/Channel';
    public const COPYRIGHT = '© 2026 NuKoma and the Channel developers';

    public Boards $boards;
    public Posting $posting;
    public Mod $mod;
    public Media $media;
    public Geo $geo;
    public Captcha $captcha;

    public function __construct(public Db $db, public array $config)
    {
        $this->config += ['base' => '/', 'rewrite' => true, 'ip_days' => 30];
        $this->media = new Media();
        $this->boards = new Boards($this);
        $this->mod = new Mod($this);
        $this->posting = new Posting($this);
        $this->geo = new Geo($this->config['geoip'] ?? dirname(__DIR__) . '/data/geoip.mmdb');
        $this->captcha = new Captcha($this);
    }

    public function setting(string $name, string $default = ''): string
    {
        return $this->db->one('SELECT value FROM settings WHERE name = ?', [$name])['value'] ?? $default;
    }

    public function setSetting(string $name, string $value): void
    {
        $this->db->transaction(function () use ($name, $value) {
            $this->db->run('DELETE FROM settings WHERE name = ?', [$name]);
            $this->db->run('INSERT INTO settings (name, value) VALUES (?, ?)', [$name, $value]);
        });
    }

    /** What every page address starts with. */
    public function prefix(): string
    {
        return $this->config['base'] . ($this->config['rewrite'] ? '' : 'index.php?/');
    }

    /** Link to a page. Falls back to index.php?/path where addresses cannot be rewritten. */
    public function url(string $path = ''): string
    {
        $path = ltrim($path, '/');
        return ($path === '' ? $this->config['base'] : $this->prefix()) . $path;
    }

    public function asset(string $path): string
    {
        return $this->config['base'] . $path;
    }
}
