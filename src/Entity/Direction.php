<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Reference table, the initial rows are in App\Domain\Network. The identifiers start from 1. */
#[ORM\Entity]
#[ORM\Table(name: 'direction')]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'uniq_direction_places', columns: ['from_place', 'to_place'])]
#[UniqueEntity(fields: ['from', 'to'], message: 'Такое направление уже есть.')]
class Direction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::SMALLINT)]
    public ?int $id = null;

    #[Assert\Length(max: 100)]
    #[ORM\Column(length: 100)]
    public string $name = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(name: 'from_place', length: 100)]
    public string $from = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(name: 'to_place', length: 100)]
    public string $to = '';

    /** Seats per day on all departures of the direction. */
    #[ORM\Column]
    public int $dayLimit = 300;

    /** Higher values come first in the admin list and on the site. */
    #[ORM\Column]
    public int $prior = 0;

    public function __construct(?int $id = null, string $from = '', string $to = '')
    {
        $this->id = $id;
        $this->from = $from;
        $this->to = $to;
        $this->name = '' === $from && '' === $to ? '' : "$from — $to";
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function refreshName(): void
    {
        $this->name = "$this->from — $this->to";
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

    public function __toString(): string
    {
        return $this->name;
    }
}
