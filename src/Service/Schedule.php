<?php

namespace App\Service;

use App\Api\Payload;
use App\Domain\Actor;
use App\Domain\DepartureKey;
use App\Domain\DepartureStatus;
use App\Domain\HoldStatus;
use App\Domain\NotificationKind;
use App\Domain\Right;
use App\Domain\TicketStatus;
use App\Entity\Departure;
use App\Entity\Direction;
use App\Entity\ScheduleSlot;
use App\Entity\SeatHold;
use App\Entity\Ticket;
use App\Entity\TransportType;
use App\Entity\Vehicle;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Departures and vehicles. Every method must run inside App\Service\Transaction::exclusive(). */
final readonly class Schedule
{
    public function __construct(
        private EntityManagerInterface $em,
        private DepartureFinder $departures,
        private AvailabilityCalculator $availability,
        private SettingsProvider $settings,
        private Booking $booking,
        private Notifier $notifier,
    ) {
    }

    /**
     * @param list<Payload> $items
     *
     * @return list<Departure>
     */
    public function create(Actor $actor, array $items, bool $publish): array
    {
        ApiException::unless($actor->can(Right::Operations));
        $created = $vehicles = [];
        foreach ($items as $item) {
            $key = $item->key();
            ApiException::unless($key->departsAt() > new \DateTimeImmutable(), 'Проверьте время рейса');
            ApiException::unless(null === $this->departures->find($key), 'Дубль · '.$key);
            $vehicle = $this->em->getRepository(Vehicle::class)->findOneBy(['code' => $item->string('bus')]);
            $capacity = $item->int('cap', 1);
            $limit = $item->int('limit');
            ApiException::unless(
                $vehicle && !$vehicle->paused && $capacity <= $vehicle->capacity && $limit <= $capacity,
                'Проверьте вместимость и лимиты',
            );
            ApiException::unless($key->transport === $vehicle->transport->index(), 'Транспорт другого вида');
            $direction = $this->em->find(Direction::class, Direction::idOf($key->direction)) ?? throw new ApiException('Проверьте направление');
            $departure = new Departure($direction, $vehicle, $key->date, $key->time, $limit);
            $departure->capacity = $capacity;
            $departure->staffQuota = $item->int('quota');
            $departure->closeMinutes = $item->int('close');
            $departure->releaseMinutes = $item->int('release');
            $departure->status = $publish ? DepartureStatus::Published : DepartureStatus::Draft;
            $this->em->persist($departure);
            // Flush at once, so the next item with the same key is found as a duplicate.
            $this->em->flush();
            $created[] = $departure;
            $vehicles[$vehicle->id] = $vehicle;
        }
        array_walk($vehicles, $this->assertNoConflicts(...));

        return $created;
    }

    /** @param list<string> $keys */
    public function change(Actor $actor, array $keys, Payload $patch): void
    {
        ApiException::unless($actor->can(Right::Operations));
        $status = $patch->has('status') ? DepartureStatus::fromLabel($patch->string('status')) : null;
        ApiException::unless(!$patch->has('status') || ($status && DepartureStatus::Draft !== $status && DepartureStatus::Moved !== $status), 'Статус недоступен');
        $limit = $patch->optionalInt('limit');
        $settings = $this->settings->get();
        $vehicles = [];
        foreach ($keys as $key) {
            $departure = $this->departures->find(DepartureKey::parse($key));
            ApiException::unless(null !== $departure, 'Рейс изменён');
            ApiException::unless(DepartureStatus::Cancelled !== $departure->status, 'Рейс отменён');
            if (null !== $limit) {
                ApiException::unless($limit <= min($departure->vehicle->capacity, $departure->capacity ?? $departure->vehicle->capacity), 'Недопустимый лимит');
                $departure->seatLimit = $limit;
            }
            $departure->staffQuota = $patch->optionalInt('quota') ?? $departure->staffQuota;
            $departure->closeMinutes = $patch->optionalInt('close') ?? $departure->closeMinutes;
            if ($patch->has('release')) {
                $departure->releaseMinutes = $patch->int('release');
                $this->refreshHolds($departure);
            }
            if (DepartureStatus::Cancelled === $status) {
                $this->cancel($departure);
            } elseif ($status) {
                $departure->status = $status;
                $vehicles[$departure->vehicle->id] = $departure->vehicle;
            }
        }
        array_walk($vehicles, $this->assertNoConflicts(...));
        $this->availability->assertUpcomingLoadFits();
    }

    /** Tickets follow the departure, because they refer to it and not to the time. */
    public function move(Actor $actor, DepartureKey $from, DepartureKey $to): Departure
    {
        ApiException::unless($actor->can(Right::Operations));
        $departure = $this->departures->find($from);
        ApiException::unless($departure && DepartureStatus::Cancelled !== $departure->status, 'Рейс изменён');
        ApiException::unless(
            $to->direction === $departure->direction->index() && $to->transport === $departure->transport->index()
            && $to->departsAt() > new \DateTimeImmutable() && null === $this->departures->find($to),
            'Недопустимый перенос или дубль',
        );
        $departure->moveTo($to->date, $to->time);
        if (DepartureStatus::Draft !== $departure->status) {
            $departure->status = DepartureStatus::Moved;
        }
        foreach ($this->liveTickets($departure) as $ticket) {
            ApiException::unless(0 === $ticket->boarded, 'Уже начата посадка');
            $this->notifier->notifyTicketHolder($ticket, NotificationKind::Move);
        }
        $this->refreshHolds($departure);
        $this->notifier->notifyTeam($departure, NotificationKind::Move);
        $this->assertNoConflicts($departure->vehicle);
        $this->availability->assertUpcomingLoadFits();

        return $departure;
    }

    public function saveVehicle(Actor $actor, Payload $data): Vehicle
    {
        ApiException::unless($actor->can(Right::Operations));
        $invalid = 'Проверьте параметры транспорта';
        $code = $data->string('id');
        $vehicle = $code ? $this->em->getRepository(Vehicle::class)->findOneBy(['code' => $code]) : new Vehicle();
        ApiException::unless(null !== $vehicle, $invalid);
        $transport = $data->transport();
        $capacity = $data->int('cap', 1, message: $invalid);
        $duration = $data->int('duration', 1, 1440, $invalid);
        $prep = $data->int('prep', 0, 1440, $invalid);
        $indexes = array_values(array_unique($data->ints('dirs', 1, 999, 999)));
        $directions = $this->em->getRepository(Direction::class)->findBy(['id' => array_map(Direction::idOf(...), $indexes)]);
        $type = $this->em->find(TransportType::class, TransportType::idOf($transport));
        ApiException::unless(null !== $type && \count($directions) === \count($indexes), $invalid);
        ApiException::unless($duration + $prep <= 1440 && (null === $vehicle->id || $vehicle->transport->index() === $transport), $invalid);

        if (null !== $vehicle->id) {
            $this->assertFitsTimetable($vehicle, $directions, $duration + $prep);
        }

        $wasPaused = null !== $vehicle->id && $vehicle->paused;
        if (null === $vehicle->id) {
            $vehicle->code = Uuid::v7()->toRfc4122();
        } else {
            $tooSmall = $this->em->createQuery(
                'SELECT COUNT(d.id) FROM App\Entity\Departure d WHERE d.vehicle = :vehicle AND d.capacity > :capacity
                 AND d.departsAt > :now AND d.status <> :cancelled',
            )->setParameters(['vehicle' => $vehicle, 'capacity' => $capacity, 'now' => new \DateTimeImmutable(), 'cancelled' => DepartureStatus::Cancelled->value])
                ->getSingleScalarResult();
            ApiException::unless(0 === (int) $tooSmall, 'Сначала измените параметры рейсов');
        }
        $vehicle->name = $data->required('name', 100, $invalid);
        $vehicle->transport = $type;
        $vehicle->capacity = $capacity;
        $vehicle->directions->clear();
        array_map($vehicle->directions->add(...), $directions);
        $vehicle->durationMinutes = $duration;
        $vehicle->prepMinutes = $prep;
        $vehicle->dayLimit = $data->int('limit', message: $invalid);
        $vehicle->paused = $data->bool('paused');
        $this->em->persist($vehicle);
        $this->em->flush();
        $this->assertNoConflicts($vehicle);
        $this->availability->assertUpcomingLoadFits();
        if (!$wasPaused && $vehicle->paused) {
            $this->notifyVehiclePaused($vehicle);
        }

        return $vehicle;
    }

    /** One vehicle cannot make two trips at the same time or go in a direction that is not allowed. */
    /** @param list<Direction> $directions */
    private function assertFitsTimetable(Vehicle $vehicle, array $directions, int $minutes): void
    {
        $previous = null;
        foreach ($this->em->getRepository(ScheduleSlot::class)->findBy(['vehicle' => $vehicle], ['time' => 'ASC']) as $slot) {
            ApiException::unless(\in_array($slot->direction, $directions, true), 'Направление есть в постоянном расписании');
            [$hours, $rest] = array_map(intval(...), explode(':', $slot->time));
            $start = $hours * 60 + $rest;
            ApiException::unless(null === $previous || $start - $previous >= $minutes, 'Рейс дольше интервала в постоянном расписании');
            $previous = $start;
        }
    }

    private function assertNoConflicts(Vehicle $vehicle): void
    {
        $this->em->flush();
        $departures = $this->em->createQuery(
            'SELECT d FROM App\Entity\Departure d WHERE d.vehicle = :vehicle AND d.status <> :cancelled AND d.departsAt > :since ORDER BY d.departsAt',
        )->setParameters(['vehicle' => $vehicle, 'cancelled' => DepartureStatus::Cancelled->value, 'since' => new \DateTimeImmutable('-1 day')])
            ->getResult();
        $gap = ($vehicle->durationMinutes + $vehicle->prepMinutes) * 60;
        $previous = null;
        foreach ($departures as $departure) {
            /** @var Departure $departure */
            ApiException::unless($vehicle->directions->contains($departure->direction), 'Направление недоступно для транспорта');
            ApiException::unless(
                !$previous || $departure->departsAt->getTimestamp() - $previous->departsAt->getTimestamp() >= $gap,
                'Пересечение рейсов · '.$departure->key(),
            );
            $previous = $departure;
        }
    }

    private function cancel(Departure $departure): void
    {
        foreach ($this->liveTickets($departure) as $ticket) {
            ApiException::unless(0 === $ticket->boarded, 'Уже начата посадка');
            $this->booking->close($ticket, TicketStatus::Cancelled);
            $this->notifier->notifyTicketHolder($ticket, NotificationKind::Cancellation);
        }
        foreach ($this->em->getRepository(SeatHold::class)->findBy(['departure' => $departure]) as $hold) {
            if ($hold->currentStatus()->isOpen()) {
                $hold->status = HoldStatus::Cancelled;
            }
        }
        foreach ($this->em->getRepository(Ticket::class)->findBy(['offer' => $departure]) as $ticket) {
            $ticket->offer = null;
        }
        $departure->status = DepartureStatus::Cancelled;
        $this->notifier->notifyTeam($departure, NotificationKind::Cancellation);
    }

    private function notifyVehiclePaused(Vehicle $vehicle): void
    {
        $tickets = $this->em->createQuery(
            'SELECT t, d FROM App\Entity\Ticket t JOIN t.departure d WHERE d.vehicle = :vehicle AND d.departsAt > :now AND t.status IN (:live)',
        )->setParameters(['vehicle' => $vehicle, 'now' => new \DateTimeImmutable(), 'live' => TicketStatus::LIVE])->getResult();
        $days = $affected = [];
        foreach ($tickets as $ticket) {
            /** @var Ticket $ticket */
            $departure = $ticket->departure;
            $days[$departure->date] ??= $this->availability->forPeriod($departure->date, $departure->date);
            $alternative = array_find(
                $days[$departure->date],
                static fn ($row) => $row->departure->direction === $departure->direction
                    && $row->departure->transport === $departure->transport && $row->free >= $ticket->passengers,
            );
            $this->notifier->notifyTicketHolder(
                $ticket,
                NotificationKind::VehicleUnavailable,
                $alternative ? 'Альтернатива '.$alternative->departure->time : 'Обратитесь в поддержку',
            );
            $affected[$departure->id] = $departure;
        }
        foreach ($affected as $departure) {
            $this->notifier->notifyTeam($departure, NotificationKind::VehicleUnavailable);
        }
    }

    private function refreshHolds(Departure $departure): void
    {
        foreach ($this->em->getRepository(SeatHold::class)->findBy(['departure' => $departure]) as $hold) {
            if ($hold->status->isOpen()) {
                $hold->refreshExpiry($this->settings->get());
            }
        }
    }

    /** @return list<Ticket> */
    private function liveTickets(Departure $departure): array
    {
        return $this->em->createQuery('SELECT t FROM App\Entity\Ticket t WHERE t.departure = :departure AND t.status IN (:live)')
            ->setParameters(['departure' => $departure, 'live' => TicketStatus::LIVE])->getResult();
    }
}
