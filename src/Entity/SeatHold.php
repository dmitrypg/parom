<?php

namespace App\Entity;

use App\Domain\HoldStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'seat_hold')]
#[ORM\Index(columns: ['departure_id', 'status'])]
#[ORM\Index(columns: ['status', 'expires_at'])]
class SeatHold
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public User $employee;

    #[ORM\ManyToOne(inversedBy: 'holds')]
    #[ORM\JoinColumn(nullable: false)]
    public Departure $departure;

    /** Seats left in the hold. */
    #[ORM\Column]
    public int $seats;

    #[ORM\Column]
    public int $requested;

    #[ORM\Column]
    public int $spent = 0;

    #[ORM\Column]
    public \DateTimeImmutable $wantedUntil;

    #[ORM\Column]
    public \DateTimeImmutable $expiresAt;

    #[ORM\Column(length: 500)]
    public string $reason = '';

    #[ORM\Column(length: 20)]
    public HoldStatus $status;

    #[ORM\ManyToOne]
    public ?User $decidedBy = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return (string) $this->seats;
    }

    /** The scheduler marks expired holds with a delay, so the time is checked too. */
    public function currentStatus(): HoldStatus
    {
        return $this->status->isOpen() && $this->expiresAt <= new \DateTimeImmutable() ? HoldStatus::Expired : $this->status;
    }

    public function refreshExpiry(Settings $settings): void
    {
        $this->expiresAt = min($this->wantedUntil, $this->departure->holdsExpireAt($settings));
    }
}
