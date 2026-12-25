<?php

namespace App\Entity;

use App\Doctrine\LocalDateType;
use App\Doctrine\LocalTimeType;
use App\Domain\DepartureKey;
use App\Domain\DepartureStatus;
use App\Domain\Moscow;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'departure')]
#[ORM\UniqueConstraint(name: 'uniq_departure', columns: ['service_date', 'direction_id', 'transport_id', 'departure_time'])]
#[ORM\Index(columns: ['vehicle_id', 'departs_at'])]
class Departure
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(name: 'service_date', type: LocalDateType::NAME)]
    public private(set) string $date;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Direction $direction;

    /** Always the type of the vehicle. The column is needed for the unique key. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) TransportType $transport;

    #[ORM\Column(name: 'departure_time', type: LocalTimeType::NAME)]
    public private(set) string $time;

    /** The same moment in UTC, for comparison with the current time. */
    #[ORM\Column]
    public private(set) \DateTimeImmutable $departsAt;

    /** Slot and date that created the departure. A moved departure keeps it, so the slot is not filled again. */
    #[ORM\Column(length: 30, unique: true, nullable: true)]
    public ?string $slotKey = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Vehicle $vehicle;

    #[ORM\Column(length: 20)]
    public DepartureStatus $status = DepartureStatus::Published;

    #[ORM\Column(nullable: true)]
    public ?int $capacity = null;

    #[ORM\Column]
    public int $seatLimit;

    /** Null means the common setting. */
    #[ORM\Column(nullable: true)]
    public ?int $staffQuota = null;

    #[ORM\Column(nullable: true)]
    public ?int $closeMinutes = null;

    #[ORM\Column(nullable: true)]
    public ?int $releaseMinutes = null;

    public function __construct(Direction $direction, Vehicle $vehicle, string $date, string $time, int $seatLimit)
    {
        $this->direction = $direction;
        $this->vehicle = $vehicle;
        $this->transport = $vehicle->transport;
        $this->seatLimit = $seatLimit;
        $this->moveTo($date, $time);
    }

    public function moveTo(string $date, string $time): void
    {
        $this->date = $date;
        $this->time = $time;
        $this->departsAt = Moscow::instant($date, $time);
    }

    public function key(): string
    {
        return (string) new DepartureKey($this->date, $this->direction->index(), $this->transport->index(), $this->time);
    }

    /** From this moment nobody can book, and the boarding begins. */
    public function bookingClosesAt(Settings $settings): \DateTimeImmutable
    {
        return $this->departsAt->modify('-'.($this->closeMinutes ?? $settings->closeMinutes).' minutes');
    }

    /** Holds of this departure are released at this moment at the latest. */
    public function holdsExpireAt(Settings $settings): \DateTimeImmutable
    {
        return $this->departsAt->modify('-'.($this->releaseMinutes ?? $settings->releaseMinutes).' minutes');
    }
}
