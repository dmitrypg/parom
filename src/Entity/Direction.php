<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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

    /** @var Collection<int, BoardingPoint> */
    #[ORM\OneToMany(targetEntity: BoardingPoint::class, mappedBy: 'direction')]
    public Collection $boardingPoints;

    /** @var Collection<int, Vehicle> */
    #[ORM\ManyToMany(targetEntity: Vehicle::class, mappedBy: 'directions')]
    public Collection $vehicles;

    /** @var Collection<int, Departure> */
    #[ORM\OneToMany(targetEntity: Departure::class, mappedBy: 'direction')]
    public Collection $departures;

    /** @var Collection<int, ScheduleSlot> */
    #[ORM\OneToMany(targetEntity: ScheduleSlot::class, mappedBy: 'direction')]
    public Collection $scheduleSlots;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'direction')]
    public Collection $users;

    /** @var Collection<int, LimitRule> */
    #[ORM\OneToMany(targetEntity: LimitRule::class, mappedBy: 'direction')]
    public Collection $limitRules;

    public function __construct(?int $id = null, string $from = '', string $to = '')
    {
        $this->id = $id;
        $this->from = $from;
        $this->to = $to;
        $this->name = '' === $from && '' === $to ? '' : "$from — $to";
        $this->boardingPoints = new ArrayCollection();
        $this->vehicles = new ArrayCollection();
        $this->departures = new ArrayCollection();
        $this->scheduleSlots = new ArrayCollection();
        $this->users = new ArrayCollection();
        $this->limitRules = new ArrayCollection();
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
