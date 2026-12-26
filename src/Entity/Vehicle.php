<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'vehicle')]
class Vehicle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 36, unique: true)]
    public string $code = '';

    #[ORM\Column(length: 100)]
    public string $name = '';

    #[ORM\ManyToOne(inversedBy: 'vehicles')]
    #[ORM\JoinColumn(nullable: false)]
    public TransportType $transport;

    #[ORM\Column]
    public int $capacity = 0;

    /** @var Collection<int, Direction> */
    #[ORM\ManyToMany(targetEntity: Direction::class, inversedBy: 'vehicles')]
    #[ORM\JoinTable(name: 'vehicle_direction')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    public Collection $directions;

    #[ORM\Column]
    public int $durationMinutes = 40;

    #[ORM\Column]
    public int $prepMinutes = 15;

    #[ORM\Column]
    public int $dayLimit = 500;

    #[ORM\Column]
    public bool $paused = false;

    /** @var Collection<int, Departure> */
    #[ORM\OneToMany(targetEntity: Departure::class, mappedBy: 'vehicle')]
    public Collection $departures;

    /** @var Collection<int, ScheduleSlot> */
    #[ORM\OneToMany(targetEntity: ScheduleSlot::class, mappedBy: 'vehicle')]
    public Collection $scheduleSlots;

    /** @var Collection<int, ScheduleTemplate> */
    #[ORM\OneToMany(targetEntity: ScheduleTemplate::class, mappedBy: 'vehicle')]
    public Collection $scheduleTemplates;

    public function __construct()
    {
        $this->directions = new ArrayCollection();
        $this->departures = new ArrayCollection();
        $this->scheduleSlots = new ArrayCollection();
        $this->scheduleTemplates = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name;
    }

    /** @return list<int> */
    public function directionIndexes(): array
    {
        return array_values($this->directions->map(static fn (Direction $d) => $d->index())->toArray());
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->code,
            'name' => $this->name,
            'v' => $this->transport->index(),
            'cap' => $this->capacity,
            'dirs' => $this->directionIndexes(),
            'duration' => $this->durationMinutes,
            'prep' => $this->prepMinutes,
            'limit' => $this->dayLimit,
            'paused' => $this->paused,
        ];
    }
}
