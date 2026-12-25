<?php

namespace App\Domain;

enum ReportFormat: string
{
    case Xlsx = 'xlsx';
    case Csv = 'csv';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
