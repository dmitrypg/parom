<?php

namespace App\Logger;

/** Hides secrets and personal data in the text of an error. */
final class Redactor
{
    private const array PATTERNS = [
        // Password in an address such as smtp://user:password@host
        '~(://[^:/\s@]*:)[^@\s]+@~' => '$1***@',
        '/\b(Bearer|Basic)\s+[\w.~+\/=-]+/i' => '$1 ***',
        '/\beyJ[\w-]+\.[\w-]+\.[\w-]+/' => '***',
        '/\b(password|passwd|secret|token|api_?key|code|пароль|код)\b(["\']?\s*(?:[:=]|=>)\s*)(["\']?)[^\s"\',;&})\]]+/iu' => '$1$2$3***',
        '/[\w.%+-]+@[\w-]+(?:\.[\w-]+)+/u' => '***@***',
        '/(?<!\d)(?:\+7|8)[\s-]?\(?\d{3}\)?[\s-]?\d{3}[\s-]?\d{2}[\s-]?\d{2}(?!\d)/' => '***',
    ];

    public static function clean(string $text): string
    {
        $text = str_replace("\0", '', mb_scrub($text));

        return preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text) ?? '***';
    }
}
