<?php

namespace App\Domain;

/**
 * Initial directions and transport types. The identifier of a row is its place in the list plus one.
 * The old interface counts from zero (assets/lib/trips.js), see index() and idOf() of the entities.
 */
final class Network
{
    /** From, to. */
    public const array DIRECTIONS = [['Керчь', 'Тамань'], ['Тамань', 'Керчь']];
    /** Name, icon. */
    public const array TRANSPORTS = [['Паром', TransportIcon::Ferry], ['Электропоезд', TransportIcon::Train], ['Катер', TransportIcon::Boat]];
}
