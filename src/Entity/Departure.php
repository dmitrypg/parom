<?php

namespace App\Entity;

use App\Doctrine\LocalDateType;
use App\Doctrine\LocalTimeType;
use App\Domain\DepartureKey;
use App\Domain\DepartureStatus;
use App\Domain\Moscow;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'departure')]
#[ORM\UniqueConstraint(name: 'uniq_departure', columns: ['service_date', 'direction_id', 'transport_id', 'departure_time'])]
#[ORM\Index(columns: ['vehicle_id', 'departs_at'])]
class Departure
{
    private const int BOARDING_HOURS = 3;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(name: 'service_date', type: LocalDateType::NAME)]
    public private(set) string $date = '';

    #[ORM\ManyToOne(inversedBy: 'departures')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Direction $direction;

    /** Always the type of the vehicle. The column is needed for the unique key. */
    #[ORM\ManyToOne(inversedBy: 'departures')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) TransportType $transport;

    #[ORM\Column(name: 'departure_time', type: LocalTimeType::NAME)]
    public private(set) string $time = '';

    /** The same moment in UTC, for comparison with the current time. */
    #[ORM\Column]
    public private(set) \DateTimeImmutable $departsAt;

    /** Slot and date that created the departure. A moved departure keeps it, so the slot is not filled again. */
    #[ORM\Column(length: 30, unique: true, nullable: true)]
    public ?string $slotKey = null;

    #[ORM\ManyToOne(inversedBy: 'departures')]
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

    /** @var Collection<int, Ticket> */
    #[ORM\OneToMany(targetEntity: Ticket::class, mappedBy: 'departure')]
    public Collection $tickets;

    /** @var Collection<int, SeatHold> */
    #[ORM\OneToMany(targetEntity: SeatHold::class, mappedBy: 'departure')]
    public Collection $holds;

    /** @var Collection<int, User> */
    #[ORM\OneToMany(targetEntity: User::class, mappedBy: 'departure')]
    public Collection $users;

    public function __construct(?Direction $direction = null, ?Vehicle $vehicle = null, string $date = '', string $time = '', int $seatLimit = 0)
    {
        $this->tickets = new ArrayCollection();
        $this->holds = new ArrayCollection();
        $this->users = new ArrayCollection();
        $this->seatLimit = $seatLimit;
        $this->departsAt = new \DateTimeImmutable();
        if (null !== $direction) {
            $this->direction = $direction;
        }
        if (null !== $vehicle) {
            $this->assignVehicle($vehicle);
        }
        if ('' !== $date && '' !== $time) {
            $this->moveTo($date, $time);
        }
    }

    public function setDate(string $date): void
    {
        if ('' !== $date && '' !== $this->time) {
            $this->moveTo($date, $this->time);

            return;
        }
        $this->date = $date;
    }

    public function setTime(string $time): void
    {
        if ('' !== $this->date && '' !== $time) {
            $this->moveTo($this->date, $time);

            return;
        }
        $this->time = $time;
    }

    public function setDirection(Direction $direction): void
    {
        $this->direction = $direction;
    }

    public function setVehicle(Vehicle $vehicle): void
    {
        $this->assignVehicle($vehicle);
    }

    public function assignVehicle(Vehicle $vehicle): void
    {
        $this->vehicle = $vehicle;
        $this->transport = $vehicle->transport;
    }

    public function moveTo(string $date, string $time): void
    {
        $this->date = $date;
        $this->time = $time;
        $this->departsAt = Moscow::instant($date, $time);
    }

    public function __toString(): string
    {
        $direction = isset($this->direction) ? (string) $this->direction : '';

        return trim("$this->date $this->time $direction");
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

    /** Passengers board on the day of the trip. The hours cover trips around midnight and delays past it. */
    public function isBoardingDay(): bool
    {
        return $this->date === Moscow::today()
            || abs($this->departsAt->getTimestamp() - time()) <= self::BOARDING_HOURS * 3600;
    }

    /** Holds of this departure are released at this moment at the latest. */
    public function holdsExpireAt(Settings $settings): \DateTimeImmutable
    {
        return $this->departsAt->modify('-'.($this->releaseMinutes ?? $settings->releaseMinutes).' minutes');
    }
}
