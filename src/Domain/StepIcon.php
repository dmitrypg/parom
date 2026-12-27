<?php

namespace App\Domain;

/** Icons that the site can draw. */
enum StepIcon: string
{
    case Calendar = 'calendar';
    case Ticket = 'ticket';
    case Clock = 'clock';
    case Scan = 'scan';

    public function label(): string
    {
        return match ($this) {
            self::Calendar => 'Календарь',
            self::Ticket => 'Билет',
            self::Clock => 'Часы',
            self::Scan => 'QR-код',
        };
    }
}
