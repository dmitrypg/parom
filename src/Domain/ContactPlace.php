<?php

namespace App\Domain;

enum ContactPlace: string
{
    case Header = 'header';
    case Footer = 'footer';

    public function label(): string
    {
        return match ($this) {
            self::Header => 'В шапке',
            self::Footer => 'В подвале',
        };
    }
}
