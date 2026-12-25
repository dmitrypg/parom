<?php

namespace App\Domain;

/** Rights of administrators. Employees use only Reports. The owner has all rights. */
enum Right: string
{
    case Reports = 'reports';
    case Operations = 'ops';
    case Config = 'config';
    case People = 'people';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
