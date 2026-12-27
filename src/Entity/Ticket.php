<?php

namespace App\Entity;

use App\Domain\TicketStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ticket')]
#[ORM\Index(columns: ['departure_id', 'status'])]
#[ORM\Index(columns: ['email'])]
class Ticket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 13, unique: true)]
    public string $number;

    /** Content of the QR code. */
    #[ORM\Column(length: 36, unique: true)]
    public string $token;

    /** Set by the client, makes a repeated request return the same ticket. */
    #[ORM\Column(length: 36, unique: true)]
    public string $requestId;

    /** Null when the passenger has no email or the storage time is over. */
    #[ORM\Column(length: 180, nullable: true)]
    public ?string $email = null;

    /** Null until the owner of the email signs in for the first time. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Client $client = null;

    #[ORM\ManyToOne(inversedBy: 'tickets')]
    #[ORM\JoinColumn(nullable: false)]
    public Departure $departure;

    #[ORM\Column]
    public int $passengers;

    /** @var list<int> kept after cancellation, current occupancy is in occupied_seat */
    #[ORM\Column(type: Types::JSON)]
    public array $seats;

    #[ORM\Column]
    public int $boarded = 0;

    #[ORM\Column]
    public int $absent = 0;

    #[ORM\Column(length: 20)]
    public TicketStatus $status = TicketStatus::Valid;

    /** Employee who made out the ticket. Null for a ticket booked by the passenger. */
    #[ORM\ManyToOne]
    public ?User $issuer = null;

    #[ORM\ManyToOne]
    public ?SeatHold $hold = null;

    #[ORM\Column(length: 60)]
    public string $source;

    #[ORM\ManyToOne]
    public ?Departure $offer = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->number;
    }

    public function canMissBoarding(int $noShowMinutes): bool
    {
        return $this->status->isLive() && $this->boarded < $this->passengers
            && $this->departure->departsAt->modify('+'.$noShowMinutes.' minutes') <= new \DateTimeImmutable();
    }

    public function isCancellable(Settings $settings): bool
    {
        return null !== $this->changeableUntil($settings);
    }

    /** An employee can move the ticket until the departure, the passenger until the booking is closed. */
    public function changeableUntil(Settings $settings, bool $byEmployee = false): ?\DateTimeImmutable
    {
        $until = $byEmployee ? $this->departure->departsAt : $this->departure->bookingClosesAt($settings);

        return TicketStatus::Valid === $this->status && $until > new \DateTimeImmutable() ? $until : null;
    }

    /** @return array<string, mixed> */
    public function toArray(bool $maskEmail = true): array
    {
        return [
            'key' => $this->departure->key(),
            'd' => $this->departure->date,
            'r' => $this->departure->direction->index(),
            'v' => $this->departure->transport->index(),
            'time' => $this->departure->time,
            'n' => $this->passengers,
            'email' => $maskEmail ? self::mask($this->email) : $this->email,
            'id' => $this->number,
            'token' => $this->token,
            'seats' => $this->seats,
            'used' => $this->boarded,
            'absent' => $this->absent,
            'boardingDay' => $this->departure->isBoardingDay(),
            'status' => $this->status->label(),
            'source' => $this->source,
            'offer' => $this->offer?->key(),
        ];
    }

    public static function mask(?string $email): string
    {
        return null === $email ? '' : mb_substr($email, 0, 1).'***@'.substr($email, strrpos($email, '@') + 1);
    }
}
