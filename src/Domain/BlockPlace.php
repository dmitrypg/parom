<?php

namespace App\Domain;

/** Places on the page. The site shows a block only in its own place. */
enum BlockPlace: string
{
    case Hero = 'hero';
    case BookingNote = 'booking_note';
    case Steps = 'steps';
    case Boarding = 'boarding';

    public function label(): string
    {
        return match ($this) {
            self::Hero => 'Главная: заголовок и подзаголовок',
            self::BookingNote => 'Пояснение под формой бронирования',
            self::Steps => 'Раздел «Как организована поездка»',
            self::Boarding => 'Раздел «Как добраться до точки посадки»',
        };
    }
}
