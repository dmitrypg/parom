<?php

namespace App\Service;

use App\Domain\Availability;
use App\Domain\HoldStatus;
use App\Domain\Moscow;
use App\Domain\TicketStatus;
use App\Entity\Departure;
use App\Entity\LimitRule;
use App\Exception\ApiException;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class AvailabilityCalculator
{
    public function __construct(
        private EntityManagerInterface $em,
        private SettingsProvider $settings,
    ) {
    }

    /** Call it after flush(): the load is read from the database. */
    public function of(Departure $departure): Availability
    {
        return $this->forPeriod($departure->date, $departure->date)[$departure->id];
    }

    /** @return array<int, Availability> by departure id, ordered by date and time */
    public function forPeriod(string $from, string $to): array
    {
        /** @var list<Departure> $departures */
        $departures = $this->em->createQuery(
            'SELECT d, v FROM App\Entity\Departure d JOIN d.vehicle v
             WHERE d.date BETWEEN :from AND :to ORDER BY d.date, d.time, d.id',
        )->setParameters(['from' => $from, 'to' => $to])->getResult();
        $rules = $this->em->createQuery('SELECT r FROM App\Entity\LimitRule r WHERE r.dateFrom <= :to AND r.dateTo >= :from')
            ->setParameters(['from' => $from, 'to' => $to])->getResult();
        [$used, $held] = $this->load($from, $to);

        $byDate = [];
        foreach ($departures as $departure) {
            $byDate[$departure->date][] = $departure;
        }
        $result = [];
        foreach ($byDate as $day) {
            $result += $this->calculateDay($day, $rules, $used, $held);
        }

        return $result;
    }

    /**
     * Checks that limits still cover the seats that are already sold or held.
     *
     * @throws ApiException
     */
    public function assertUpcomingLoadFits(bool $flush = true): void
    {
        if ($flush) {
            $this->em->flush();
        }
        $today = Moscow::today();
        $connection = $this->em->getConnection();
        $last = $connection->fetchOne('SELECT MAX(service_date) FROM departure') ?: $today;
        $maxSeats = $connection->fetchAllKeyValue(
            'SELECT s.departure_id, MAX(s.seat) FROM occupied_seat s JOIN departure d ON d.id = s.departure_id
             WHERE d.service_date >= ? GROUP BY s.departure_id',
            [$today],
        );
        foreach ($this->forPeriod($today, max($today, $last)) as $id => $row) {
            if (0 === $row->used + $row->held) {
                continue;
            }
            ApiException::unless($row->left >= 0 && $row->departure->status->isPublic(), 'Лимит ниже подтверждённых мест и резервов');
            ApiException::unless(($maxSeats[$id] ?? 0) <= $row->capacity, 'Номер занятого места превышает вместимость');
        }
    }

    /** @return array{array<int, int>, array<int, int>} seats in tickets and in holds by departure id */
    private function load(string $from, string $to): array
    {
        $connection = $this->em->getConnection();
        $used = $connection->fetchAllKeyValue(
            'SELECT t.departure_id, SUM(t.passengers) FROM ticket t JOIN departure d ON d.id = t.departure_id
             WHERE d.service_date BETWEEN ? AND ? AND t.status IN (?) GROUP BY t.departure_id',
            [$from, $to, TicketStatus::LIVE],
            [2 => ArrayParameterType::STRING],
        );
        $held = $connection->fetchAllKeyValue(
            'SELECT h.departure_id, SUM(h.seats) FROM seat_hold h JOIN departure d ON d.id = h.departure_id
             WHERE d.service_date BETWEEN ? AND ? AND h.status = ? AND h.expires_at > ? GROUP BY h.departure_id',
            [$from, $to, HoldStatus::Active->value, gmdate('Y-m-d H:i:s')],
        );

        return [array_map(intval(...), $used), array_map(intval(...), $held)];
    }

    /**
     * @param list<Departure>  $departures of one date
     * @param list<LimitRule>  $rules
     * @param array<int, int>  $used
     * @param array<int, int>  $held
     *
     * @return array<int, Availability>
     */
    private function calculateDay(array $departures, array $rules, array $used, array $held): array
    {
        $settings = $this->settings->get();
        $total = 0;
        $byDirection = $byTransport = $byVehicle = $byRule = [];
        $applies = static fn (LimitRule $rule, Departure $d) => $rule->appliesTo($d);
        foreach ($departures as $d) {
            $seats = ($used[$d->id] ?? 0) + ($held[$d->id] ?? 0);
            $total += $seats;
            $byDirection[$d->direction->id] = ($byDirection[$d->direction->id] ?? 0) + $seats;
            $byTransport[$d->transport->id] = ($byTransport[$d->transport->id] ?? 0) + $seats;
            $byVehicle[$d->vehicle->id] = ($byVehicle[$d->vehicle->id] ?? 0) + $seats;
            foreach ($rules as $rule) {
                if ($applies($rule, $d)) {
                    $byRule[$rule->id] = ($byRule[$rule->id] ?? 0) + $seats;
                }
            }
        }

        $now = time();
        $result = [];
        foreach ($departures as $d) {
            $own = ($used[$d->id] ?? 0) + ($held[$d->id] ?? 0);
            $capacity = min($d->vehicle->capacity, $d->capacity ?? $d->vehicle->capacity);
            $limit = min($capacity, $d->seatLimit);
            $left = [
                $limit - $own,
                $settings->dayLimit - $total,
                $d->direction->dayLimit - $byDirection[$d->direction->id],
                $d->transport->dayLimit - $byTransport[$d->transport->id],
                $d->vehicle->dayLimit - $byVehicle[$d->vehicle->id],
            ];
            foreach ($rules as $rule) {
                if ($applies($rule, $d)) {
                    $left[] = $rule->seatLimit - $byRule[$rule->id];
                }
            }
            $close = $d->closeMinutes ?? $settings->closeMinutes;
            $minutes = ($d->departsAt->getTimestamp() - $now) / 60;
            $result[$d->id] = new Availability(
                departure: $d,
                capacity: $capacity,
                limit: $limit,
                quota: $d->staffQuota ?? $settings->staffQuota,
                closeMinutes: $close,
                releaseMinutes: $d->releaseMinutes ?? $settings->releaseMinutes,
                used: $used[$d->id] ?? 0,
                held: $held[$d->id] ?? 0,
                dayLoad: $total,
                left: min($left),
                closed: $d->vehicle->paused || $minutes <= $close || $minutes > $settings->openDays * 1440 || !$d->status->acceptsBooking(),
            );
        }

        return $result;
    }
}
