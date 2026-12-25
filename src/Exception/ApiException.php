<?php

namespace App\Exception;

/** The message is shown to the user as is. */
final class ApiException extends \RuntimeException
{
    public const string DENIED = 'Нет доступа';

    /** @phpstan-assert true $condition */
    public static function unless(bool $condition, string $message = self::DENIED): void
    {
        if (!$condition) {
            throw new self($message);
        }
    }
}
