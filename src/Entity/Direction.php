<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Reference table, the initial rows are in App\Domain\Network. The identifiers start from 1. */
#[ORM\Entity]
#[ORM\Table(name: 'direction')]
class Direction
{
    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT)]
    public int $id;

    #[ORM\Column(length: 100)]
    public string $name;

    #[ORM\Column(name: 'from_place', length: 100)]
    public string $from;

    #[ORM\Column(name: 'to_place', length: 100)]
    public string $to;

    /** Seats per day on all departures of the direction. */
    #[ORM\Column]
    public int $dayLimit = 300;

    public function __construct(int $id, string $from, string $to)
    {
        $this->id = $id;
        $this->from = $from;
        $this->to = $to;
        $this->name = "$from — $to";
    }

    /** Number of the row in the old interface. */
    public function index(): int
    {
        return $this->id - 1;
    }

    public static function idOf(int $index): int
    {
        return $index + 1;
    }
}
