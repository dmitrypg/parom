<?php

namespace App\Domain;

/**
 * Rows that app:install writes to an empty database. After that only the tables are used.
 * New rows must continue the identifiers without gaps: the interface counts the rows from zero,
 * see index() and idOf() of the entities.
 */
final class Network
{
    /** From, to. */
    public const array DIRECTIONS = [['Керчь', 'Тамань'], ['Тамань', 'Керчь']];
    /** Name, icon. */
    public const array TRANSPORTS = [['Паром', TransportIcon::Ferry], ['Электропоезд', TransportIcon::Train], ['Катер', TransportIcon::Boat]];
}
