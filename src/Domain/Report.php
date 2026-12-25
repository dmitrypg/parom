<?php

namespace App\Domain;

/** Reports of an employee. */
enum Report: string
{
    case Bookings = 'bookings';
    case Boardings = 'boardings';
    case NoShows = 'no_shows';
    case Holds = 'holds';
    case Load = 'load';
    case StaffTickets = 'staff_tickets';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Bookings => 'Бронирования',
            self::Boardings => 'Посадка',
            self::NoShows => 'Неявки',
            self::Holds => 'Квоты',
            self::Load => 'Загрузка',
            self::StaffTickets => 'Билеты сотрудников',
        };
    }
}
