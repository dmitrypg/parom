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
#[ORM\Table(name: 'transport_type')]
#[ORM\UniqueConstraint(name: 'uniq_transport_type_slug', columns: ['slug'])]
#[UniqueEntity(fields: ['slug'], message: 'Такой slug уже есть.')]
class TransportType
{
    public const string ICON_DIR = '/transport_type/';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::SMALLINT)]
    public ?int $id = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(length: 100)]
    public string $name = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Укажите название на латинице: строчные буквы, цифры и дефис.')]
    #[ORM\Column(length: 100)]
    public string $slug = '';

    /** File name in public/transport_type. */
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255)]
    public string $icon = '';

    /** Seats per day on all departures of the type. */
    #[ORM\Column]
    public int $dayLimit = 500;

    /** False hides the type from the booking form. Tickets and staff still see it. */
    #[ORM\Column]
    public bool $visible = true;

    /** @var Collection<int, BoardingPoint> */
    #[ORM\OneToMany(targetEntity: BoardingPoint::class, mappedBy: 'transport')]
    public Collection $boardingPoints;

    /** @var Collection<int, Vehicle> */
    #[ORM\OneToMany(targetEntity: Vehicle::class, mappedBy: 'transport')]
    public Collection $vehicles;

    /** @var Collection<int, Departure> */
    #[ORM\OneToMany(targetEntity: Departure::class, mappedBy: 'transport')]
    public Collection $departures;

    /** @var Collection<int, ScheduleSlot> */
    #[ORM\OneToMany(targetEntity: ScheduleSlot::class, mappedBy: 'transport')]
    public Collection $scheduleSlots;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'transport')]
    public Collection $users;

    /** @var Collection<int, LimitRule> */
    #[ORM\OneToMany(targetEntity: LimitRule::class, mappedBy: 'transport')]
    public Collection $limitRules;

    public function __construct(?int $id = null, string $name = '', string $slug = '', string $icon = '')
    {
        $this->id = $id;
        $this->name = $name;
        $this->slug = $slug;
        $this->icon = $icon;
        $this->boardingPoints = new ArrayCollection();
        $this->vehicles = new ArrayCollection();
        $this->departures = new ArrayCollection();
        $this->scheduleSlots = new ArrayCollection();
        $this->users = new ArrayCollection();
        $this->limitRules = new ArrayCollection();
    }

    public function iconUrl(): string
    {
        return str_starts_with($this->icon, '/') ? $this->icon : self::ICON_DIR.$this->icon;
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
