<?php
declare(strict_types=1);

mb_internal_encoding('UTF-8');

/** A problem whose message is safe to show to the visitor. */
class UserError extends Exception
{
    public function __construct(string $message, public int $status = 400)
    {
        parent::__construct($message);
    }
}

/** Translates English interface text and fills in {placeholders}. */
function __(string $english, array $values = []): string
{
    $text = Lang::translate($english);
    foreach ($values as $name => $value) {
        $text = str_replace('{' . $name . '}', (string) $value, $text);
    }
    return $text;
}

spl_autoload_register(function (string $class): void {
    $file = __DIR__ . "/$class.php";
    if (is_file($file)) {
        require $file;
    }
});
