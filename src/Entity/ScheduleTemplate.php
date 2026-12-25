<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Saved parameters of a departure series. */
#[ORM\Entity]
#[ORM\Table(name: 'schedule_template')]
class ScheduleTemplate
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $id;

    #[ORM\Column(length: 200)]
    public string $name;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Vehicle $vehicle;

    /** @var list<int> 0 is Sunday */
    #[ORM\Column(type: Types::JSON)]
    public array $weekdays;

    /** @var list<string> Moscow time, "09:00" */
    #[ORM\Column(type: Types::JSON)]
    public array $times;

    #[ORM\Column]
    public int $capacity;

    #[ORM\Column]
    public int $seatLimit;

    #[ORM\Column]
    public int $staffQuota;

    #[ORM\Column]
    public int $closeMinutes;

    #[ORM\Column]
    public int $releaseMinutes;
}
