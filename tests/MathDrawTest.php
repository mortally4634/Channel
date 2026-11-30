<?php
declare(strict_types=1);

function fmtMath(string $text, bool $math = true): string
{
    return Format::render($text, 't', fn (string $board, ?int $no): ?string => "/$board/$no", true, $math);
}

test('math: inline maths is marked up and escaped, not otherwise formatted', function () {
    same('a <span class="math">x&gt;&gt;2 &lt;b&gt; [spoiler]</span> b', fmtMath('a [math]x>>2 <b> [spoiler][/math] b'));
});

test('math: text after inline maths is not mistaken for a new line', function () {
    same('<span class="math">x</span>&gt; y', fmtMath('[math]x[/math]> y'));
});

test('math: display maths may span lines', function () {
    same("<div class=\"math mathBlock\">a\n&gt;b</div>", fmtMath("[eqn]a\n>b[/eqn]"));
});

test('math: tags are literal where maths is off', function () {
    same('[math]x[/math] [eqn]y[/eqn]', fmtMath('[math]x[/math] [eqn]y[/eqn]', false));
});

test('math: code blocks win over maths', function () {
    same('<pre class="code">[math]x[/math]</pre>', fmtMath('[code][math]x[/math][/code]'));
});

test('math: moving a thread leaves formulas alone', function () {
    $app = twoBoards();
    [$stay] = post($app, null);
    [$t] = post($app, null, ['comment' => 'x']);
    post($app, $t, ['comment' => "[math]n>>1[/math] [eqn]a >>{$t}[/eqn] >>1"]);
    $new = $app->mod->move(staff($app, 'moderator'), 't', $t, 'g');
    same("[math]n>>1[/math] [eqn]a >>{$t}[/eqn] >>>/t/1", $app->boards->thread('g', $new)['posts'][1]['comment']);
});

test('boards: maths and drawing are off until switched on', function () {
    $app = site();
    same([false, false], [$app->boards->get('t')['math'], $app->boards->get('t')['drawing']]);
    $app = site(['math' => true, 'drawing' => true]);
    same([true, true], [$app->boards->get('t')['math'], $app->boards->get('t')['drawing']]);
});

test('api: the feed marks up maths only on maths boards', function () {
    $app = site(['math' => true]);
    [$t] = post($app, null, ['comment' => '[math]e[/math]']);
    contains('class="math"', Api::thread($app, 't', $t)['posts'][0]['com']);
});
