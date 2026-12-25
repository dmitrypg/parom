<?php

namespace App\Domain;

/** Icons that the site can draw. */
enum StepIcon: string
{
    case Calendar = 'calendar';
    case Ticket = 'ticket';
    case Clock = 'clock';
    case Scan = 'scan';
}
