<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** The primary key makes it impossible to sell a seat twice. */
#[ORM\Entity]
#[ORM\Table(name: 'occupied_seat')]
class OccupiedSeat
{
    #[ORM\Id]
    #[ORM\ManyToOne]
    public Departure $departure;

    #[ORM\Id]
    #[ORM\Column]
    public int $seat;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Ticket $ticket;
}
