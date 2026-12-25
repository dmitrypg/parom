<?php

namespace App\Entity;

use App\Domain\TransportIcon;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Reference table, the initial rows are in App\Domain\Network. The identifiers start from 1. */
#[ORM\Entity]
#[ORM\Table(name: 'transport_type')]
class TransportType
{
    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT)]
    public int $id;

    #[ORM\Column(length: 100)]
    public string $name;

    #[ORM\Column(length: 20)]
    public TransportIcon $icon;

    /** Seats per day on all departures of the type. */
    #[ORM\Column]
    public int $dayLimit = 500;

    public function __construct(int $id, string $name, TransportIcon $icon)
    {
        $this->id = $id;
        $this->name = $name;
        $this->icon = $icon;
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
