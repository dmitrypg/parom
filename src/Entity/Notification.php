<?php

namespace App\Entity;

use App\Domain\NotificationKind;
use App\Domain\NotificationState;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notification')]
#[ORM\Index(columns: ['created_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $id;

    #[ORM\Column(length: 180)]
    public string $recipient;

    #[ORM\Column(length: 40)]
    public NotificationKind $kind;

    #[ORM\Column(length: 200)]
    public string $subject;

    #[ORM\ManyToOne]
    public ?Departure $departure = null;

    #[ORM\ManyToOne]
    public ?Ticket $ticket = null;

    #[ORM\Column(length: 500)]
    public string $info = '';

    #[ORM\Column(length: 20)]
    public NotificationState $state = NotificationState::Pending;

    #[ORM\Column]
    public int $tries = 0;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }
}
