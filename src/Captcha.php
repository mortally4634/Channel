<?php
declare(strict_types=1);

/** Built-in image check. It stops simple bots only; determined ones can read it. */
final class Captcha
{
    private const LETTERS = 'ACDEFHJKLMNPRTUVWXY34679';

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

    /** Each code can be tried once. */
    public static function check(string $answer): bool
    {
        $stored = $_SESSION['captcha'] ?? null;
        unset($_SESSION['captcha']);
        return $stored !== null && $stored['expires'] >= time() && hash_equals($stored['code'], strtoupper(trim($answer)));
    }
}
