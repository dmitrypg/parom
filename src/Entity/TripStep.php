<?php

namespace App\Entity;

use App\Domain\StepIcon;
use Doctrine\ORM\Mapping as ORM;

/** Step in the section "Как организована поездка". */
#[ORM\Entity]
#[ORM\Table(name: 'trip_step')]
class TripStep
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 300)]
    public string $text = '';

    #[ORM\Column(length: 20)]
    public StepIcon $icon = StepIcon::Calendar;

    #[ORM\Column]
    public int $position = 0;

    #[ORM\Column]
    public bool $enabled = true;
}
