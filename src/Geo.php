<?php
declare(strict_types=1);

/**
 * Country lookup in a MaxMind-format (.mmdb) database such as GeoLite2 Country
 * or DB-IP Lite. Reads only what it needs from the file.
 */
final class Geo
{
    private const MARKER = "\xab\xcd\xefMaxMind.com";

    private static ?array $names = null;
    private $file = null;
    private int $nodes = 0;
    private int $recordSize = 0;
    private int $ipVersion = 0;

    public function __construct(private string $path)
    {
    }

    /** A known two-letter country code, or an empty string. */
    public static function code(string $code): string
    {
        $code = strtoupper($code);
        return isset(self::names()[$code]) ? $code : '';
    }

    public static function name(string $code): string
    {
        return self::names()[strtoupper($code)] ?? '';
    }

    private static function names(): array
    {
        return self::$names ??= require __DIR__ . '/countries.php';
    }

    public function available(): bool
    {
        try {
            return $this->open();
        } catch (Throwable) {
            return false;
        }
    }

    public function lookup(string $ip): string
    {
        try {
            if (!filter_var($ip, FILTER_VALIDATE_IP) || !$this->open()) {
                return '';
            }
            $packed = inet_pton($ip);
            if (strlen($packed) === 16 && $this->ipVersion === 4) {
                return '';
            }
            if (strlen($packed) === 4 && $this->ipVersion === 6) {
                $packed = str_repeat("\0", 12) . $packed;
            }
            $node = 0;
            for ($bit = 0; $bit < strlen($packed) * 8 && $node < $this->nodes; $bit++) {
                $node = $this->record($node, (ord($packed[$bit >> 3]) >> (7 - $bit % 8)) & 1);
            }
            if ($node <= $this->nodes) {
                return '';
            }
            $dataStart = intdiv($this->recordSize * 2, 8) * $this->nodes + 16;
            [$data] = $this->decode($dataStart + $node - $this->nodes - 16, $dataStart);
            return self::code((string) ($data['country']['iso_code'] ?? $data['registered_country']['iso_code'] ?? ''));
        } catch (Throwable) {
            return '';
        }
    }

    private function open(): bool
    {
        if ($this->file !== null) {
            return $this->nodes > 0;
        }
        if (!is_file($this->path)) {
            return false;
        }
        $this->file = fopen($this->path, 'rb');
        $size = filesize($this->path);
        $tail = min($size, 131072);
        $end = $this->read($size - $tail, $tail);
        $at = strrpos($end, self::MARKER);
        if ($at === false) {
            return false;
        }
        $start = $size - $tail + $at + strlen(self::MARKER);
        [$meta] = $this->decode($start, $start);
        $this->recordSize = (int) ($meta['record_size'] ?? 0);
        $this->ipVersion = (int) ($meta['ip_version'] ?? 0);
        if (!in_array($this->recordSize, [24, 28, 32], true)) {
            return false;
        }
        $this->nodes = (int) ($meta['node_count'] ?? 0);
        return $this->nodes > 0;
    }

    private function read(int $at, int $length): string
    {
        if ($length === 0) {
            return '';
        }
        if ($at < 0 || fseek($this->file, $at) !== 0) {
            throw new RuntimeException('Bad offset');
        }
        $bytes = fread($this->file, $length);
        if ($bytes === false || strlen($bytes) !== $length) {
            throw new RuntimeException('Truncated database');
        }
        return $bytes;
    }

    private static function integer(string $bytes): int
    {
        $value = 0;
        foreach (str_split($bytes) as $byte) {
            $value = ($value << 8) | ord($byte);
        }
        return $value;
    }

    private function record(int $node, int $side): int
    {
        $width = intdiv($this->recordSize * 2, 8);
        $bytes = $this->read($node * $width, $width);
        if ($this->recordSize === 28) {
            $middle = ord($bytes[3]);
            $high = $side === 0 ? $middle >> 4 : $middle & 0x0F;
            return ($high << 24) | self::integer(substr($bytes, $side === 0 ? 0 : 4, 3));
        }
        $half = intdiv($width, 2);
        return self::integer(substr($bytes, $side * $half, $half));
    }

    /** @return array{0: mixed, 1: int} the value at $at and the position after it */
    private function decode(int $at, int $base, int $depth = 0): array
    {
        if ($depth > 16) {
            throw new RuntimeException('Database nests too deeply');
        }
        $control = ord($this->read($at++, 1));
        $type = $control >> 5;
        if ($type === 1) { // pointer
            $length = (($control >> 3) & 3) + 1;
            $raw = self::integer($this->read($at, $length));
            $high = $control & 7;
            $target = match ($length) {
                1 => ($high << 8) | $raw,
                2 => (($high << 16) | $raw) + 2048,
                3 => (($high << 24) | $raw) + 526336,
                4 => $raw,
            };
            return [$this->decode($base + $target, $base, $depth + 1)[0], $at + $length];
        }
        if ($type === 0) {
            $type = ord($this->read($at++, 1)) + 7;
        }
        $size = $control & 31;
        if ($size >= 29) {
            $extra = $size - 28;
            $size = [1 => 29, 2 => 285, 3 => 65821][$extra] + self::integer($this->read($at, $extra));
            $at += $extra;
        }
        if ($type === 7 || $type === 11) { // map, array
            if ($size > 10000) {
                throw new RuntimeException('Database record is too large');
            }
            $out = [];
            for ($i = 0; $i < $size; $i++) {
                [$first, $at] = $this->decode($at, $base, $depth + 1);
                if ($type === 11) {
                    $out[] = $first;
                } else {
                    [$out[(string) $first], $at] = $this->decode($at, $base, $depth + 1);
                }
            }
            return [$out, $at];
        }
        if ($type === 14) { // boolean
            return [$size !== 0, $at];
        }
        $bytes = $this->read($at, $size);
        $value = in_array($type, [5, 6, 8, 9], true) ? self::integer($bytes) : $bytes;
        return [$value, $at + $size];
    }
}
