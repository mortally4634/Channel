<?php
declare(strict_types=1);

/** Tripcodes. "name#password" is the classic, weak kind; "name##password" uses the server secret. */
final class Trip
{
    /** @return array{0: string, 1: string} name and tripcode */
    public static function parse(string $field, string $secret): array
    {
        [$name, $password] = array_pad(explode('#', $field, 2), 2, '');
        $name = trim(str_replace('!', '', $name));
        if (str_starts_with($password, '#')) {
            $password = substr($password, 1);
            $trip = $password === '' ? ''
                : '!!' . substr(base64_encode(hash_hmac('sha256', $password, "trip|$secret", true)), 0, 10);
        } else {
            $trip = $password === '' ? '' : self::classic($password);
        }
        return [$name, $trip];
    }

    private static function classic(string $password): string
    {
        $password = mb_convert_encoding($password, 'SJIS-win', 'UTF-8');
        $password = str_replace(['&', '"', '<', '>'], ['&amp;', '&quot;', '&lt;', '&gt;'], $password);
        $salt = substr($password . 'H.', 1, 2);
        $salt = preg_replace('/[^.-z]/', '.', $salt);
        $salt = strtr($salt, ':;<=>?@[\\]^_`', 'ABCDEFGabcdef');
        return '!' . substr(crypt($password, $salt), -10);
    }
}
