<?php
declare(strict_types=1);

/** Every English phrase the interface asks to have translated. */
function phrases(): array
{
    $found = [];
    foreach (glob(__DIR__ . '/../src/*.php') as $file) {
        preg_match_all("~(?:\b__|->t)\(\s*'((?:[^'\\\\]|\\\\.)*)'~", file_get_contents($file), $m);
        array_push($found, ...array_map('stripslashes', $m[1]));
        // Longer texts are double-quoted so that they can contain \n.
        preg_match_all('~(?:\b__|->t)\(\s*"((?:[^"\\\\]|\\\\.)*)"~', file_get_contents($file), $m);
        array_push($found, ...array_map('stripcslashes', $m[1]));
    }
    return array_values(array_unique(array_merge($found, Lang::JS, Mod::REASONS)));
}

test('lang: English passes through with values filled in', function () {
    Lang::set('en');
    same('Hello Bob', __('Hello {name}', ['name' => 'Bob']));
});

test('lang: an unknown language falls back to English', function () {
    Lang::set('../../etc/passwd');
    same('en', Lang::current());
});

test('lang: every shipped language translates every phrase', function () {
    $phrases = phrases();
    same(true, count($phrases) > 150);
    $languages = Lang::available();
    same([], array_diff(['en', 'es', 'fr', 'de'], array_keys($languages)));
    foreach (array_keys($languages) as $code) {
        if ($code === 'en') {
            continue;
        }
        $table = (require __DIR__ . "/../lang/$code.php")['phrases'];
        same([], array_values(array_diff($phrases, array_keys($table))));
        foreach ($table as $english => $translated) {
            preg_match_all('/\{\w+\}/', $english, $a);
            preg_match_all('/\{\w+\}/', $translated, $b);
            sort($a[0]);
            sort($b[0]);
            same([$code, $english, $a[0]], [$code, $english, $b[0]]);
        }
    }
});

test('lang: every phrase used by the browser script is listed', function () {
    $script = file_get_contents(__DIR__ . '/../public/js/channel.js') . file_get_contents(__DIR__ . '/../public/js/draw.js');
    preg_match_all("~\bt\('((?:[^'\\\\]|\\\\.)*)'~", $script, $m);
    same([], array_values(array_diff(array_map('stripslashes', $m[1]), Lang::JS)));
});

test('lang: refusals are translated', function () {
    $app = site();
    Lang::set('es');
    try {
        post($app, 999);
        throw new RuntimeException('expected refusal');
    } catch (UserError $e) {
        contains('hilo', $e->getMessage());
    } finally {
        Lang::set('en');
    }
});
