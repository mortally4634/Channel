<?php
declare(strict_types=1);

function fmt(string $text, bool $spoilers = true): string
{
    // Post 5 exists in thread 1 on /t/; board /g/ exists.
    return Format::render($text, 't', function (string $board, ?int $no): ?string {
        if ($no === null) {
            return in_array($board, ['t', 'g'], true) ? "/$board/" : null;
        }
        return $board === 't' && $no === 5 ? "/t/thread/1#p5" : null;
    }, $spoilers);
}

test('format: markup in a comment is shown as text', function () {
    same('&lt;script&gt;alert(1)&lt;/script&gt;', fmt('<script>alert(1)</script>'));
});

test('format: quotes in text cannot break out of attributes', function () {
    $html = fmt('http://x.test/"onmouseover="alert(1)');
    lacks('"onmouseover', $html);
});

test('format: only http and https become links', function () {
    lacks('<a', fmt('javascript:alert(1) data:text/html,x'));
    contains('href="https://example.test/a?b=1&amp;c=2"', fmt('see https://example.test/a?b=1&c=2.'));
});

test('format: greentext wraps a quoted line', function () {
    same('<span class="quote">&gt;implying</span><br>no', fmt(">implying\nno"));
});

test('format: quote link points at an existing post', function () {
    same('<a class="quotelink" href="/t/thread/1#p5">&gt;&gt;5</a>', fmt('>>5'));
});

test('format: quote link to a missing post is dead', function () {
    same('<span class="deadlink">&gt;&gt;99</span>', fmt('>>99'));
});

test('format: cross board links', function () {
    same('<a class="quotelink" href="/g/">&gt;&gt;&gt;/g/</a>', fmt('>>>/g/'));
    same('<span class="deadlink">&gt;&gt;&gt;/zz/1</span>', fmt('>>>/zz/1'));
});

test('format: spoilers stay properly nested across greentext lines', function () {
    same('<span class="quote">&gt;a <s>b</s></span><br><s>c</s> d', fmt(">a [spoiler]b\nc[/spoiler] d"));
});

test('format: spoiler tags are literal where spoilers are off', function () {
    same('[spoiler]x[/spoiler]', fmt('[spoiler]x[/spoiler]', false));
});

test('format: code blocks are escaped and not otherwise formatted', function () {
    same('<pre class="code">&gt;&gt;5 &lt;b&gt;</pre>', fmt('[code]>>5 <b>[/code]'));
});

test('format: excessive blank lines are collapsed', function () {
    same('a<br><br>b', fmt("a\n\n\n\n\nb"));
});
