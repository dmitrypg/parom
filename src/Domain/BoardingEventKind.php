<?php

namespace App\Domain;

enum BoardingEventKind: string
{
    case Boarded = 'boarded';
    case NoShow = 'no_show';
    /** An administrator cancelled a boarding that was marked by mistake. */
    case Undone = 'undone';

    public function label(): string
    {
        return match ($this) {
            self::Boarded => 'Посадка',
            self::NoShow => 'Неявка',
            self::Undone => 'Отмена посадки',
        };
    }
}
