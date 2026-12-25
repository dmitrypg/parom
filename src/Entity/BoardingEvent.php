<?php

namespace App\Entity;

use App\Domain\BoardingEventKind;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'boarding_event')]
class BoardingEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public Ticket $ticket,
        #[ORM\Column(length: 20)]
        public BoardingEventKind $kind,
        #[ORM\Column]
        public int $passengers,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public User $employee,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}
