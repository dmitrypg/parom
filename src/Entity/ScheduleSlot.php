<?php

namespace App\Entity;

use App\Doctrine\LocalTimeType;
use Doctrine\ORM\Mapping as ORM;

/** Base timetable: App\Service\ScheduleFiller creates departures from the slots. */
#[ORM\Entity]
#[ORM\Table(name: 'schedule_slot')]
#[ORM\UniqueConstraint(columns: ['direction_id', 'transport_id', 'departure_time'])]
class ScheduleSlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'scheduleSlots')]
    #[ORM\JoinColumn(nullable: false)]
    public Direction $direction;

    #[ORM\ManyToOne(inversedBy: 'scheduleSlots')]
    #[ORM\JoinColumn(nullable: false)]
    public TransportType $transport;

    #[ORM\Column(name: 'departure_time', type: LocalTimeType::NAME)]
    public string $time = '';

    #[ORM\ManyToOne(inversedBy: 'scheduleSlots')]
    #[ORM\JoinColumn(nullable: false)]
    public Vehicle $vehicle;

    #[ORM\Column]
    public int $seatLimit = 0;

    public function __toString(): string
    {
        $direction = isset($this->direction) ? (string) $this->direction : '';

        return trim("$this->time $direction");
    }
}
