<?php

namespace App\Domain;

/** Places on the page. The site shows a block only in its own place. */
enum BlockPlace: string
{
    case Hero = 'hero';
    case BookingNote = 'booking_note';
    case Steps = 'steps';
    case Boarding = 'boarding';
}
