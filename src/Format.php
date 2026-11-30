<?php
declare(strict_types=1);

/** Turns raw post text into HTML. Everything that is not recognised markup is escaped. */
final class Format
{
    private const TOKENS = '~(\[spoiler\]|\[/spoiler\]|>>>/[a-z0-9]{1,10}/\d{0,12}|>>\d{1,12}|https?://[^\s<>"\[\]]+)~i';

    public static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param callable(string, ?int): ?string $resolve returns the address of a board or post, or null */
    public static function render(string $text, string $board, callable $resolve, bool $spoilers = true, bool $math = false): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text);
        // Blocks that are kept exactly as typed. Maths is typeset in the browser.
        $blocks = $math ? '~(\[code\].*?\[/code\]|\[eqn\].*?\[/eqn\])~s' : '~(\[code\].*?\[/code\])~s';
        $html = '';
        foreach (preg_split($blocks, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            if ($i % 2 === 0) {
                $html .= self::prose($part, $board, $resolve, $spoilers, $math);
            } elseif (str_starts_with($part, '[code]')) {
                $html .= '<pre class="code">' . self::e(trim(substr($part, 6, -7), "\n")) . '</pre>';
            } else {
                $html .= '<div class="math mathBlock">' . self::e(trim(substr($part, 5, -6), "\n")) . '</div>';
            }
        }
        return $html;
    }

    private static function prose(string $text, string $board, callable $resolve, bool $spoilers, bool $math): string
    {
        $tokens = $math ? str_replace('~(', '~(\[math\].*?\[/math\]|', self::TOKENS) : self::TOKENS;
        $open = 0;
        $lines = [];
        foreach (explode("\n", preg_replace('/\n{3,}/', "\n\n", $text)) as $line) {
            $quote = preg_match('~^>(?!>\d|>>/[a-z0-9]+/)~i', $line) === 1;
            // Spoilers are closed and reopened on each line so tags never cross a quote span.
            $out = str_repeat('<s>', $open);
            foreach (preg_split($tokens, $line, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $token) {
                if ($i % 2 === 0) {
                    $out .= self::e($token);
                } elseif ($math && str_starts_with($token, '[math]')) {
                    $out .= '<span class="math">' . self::e(substr($token, 6, -7)) . '</span>';
                } elseif ($spoilers && strcasecmp($token, '[spoiler]') === 0) {
                    $open++;
                    $out .= '<s>';
                } elseif ($spoilers && $open > 0 && strcasecmp($token, '[/spoiler]') === 0) {
                    $open--;
                    $out .= '</s>';
                } elseif (str_starts_with($token, '>>>/')) {
                    [, $target, $no] = explode('/', $token);
                    $out .= self::quoteLink($token, $resolve(strtolower($target), $no === '' ? null : (int) $no));
                } elseif (str_starts_with($token, '>>')) {
                    $out .= self::quoteLink($token, $resolve($board, (int) substr($token, 2)));
                } elseif ($token[0] !== '[') {
                    $url = rtrim($token, ".,!?:;)'");
                    $out .= '<a class="linkified" href="' . self::e($url) . '" target="_blank" rel="nofollow noreferrer noopener">'
                        . self::e($url) . '</a>' . self::e(substr($token, strlen($url)));
                } else {
                    $out .= self::e($token);
                }
            }
            $out .= str_repeat('</s>', $open);
            $lines[] = $quote ? "<span class=\"quote\">$out</span>" : $out;
        }
        return implode('<br>', $lines);
    }

    private static function quoteLink(string $label, ?string $href): string
    {
        return $href === null
            ? '<span class="deadlink">' . self::e($label) . '</span>'
            : '<a class="quotelink" href="' . self::e($href) . '">' . self::e($label) . '</a>';
    }
}
