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
    /** Name, slug, icon file in public/transport_type. */
    public const array TRANSPORTS = [['Паром', 'parom', 'parom.svg'], ['Электропоезд', 'elektropoezd', 'elektropoezd.svg'], ['Катер', 'kater', 'kater.svg']];
}
