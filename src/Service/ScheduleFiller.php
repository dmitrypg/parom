<?php

namespace App\Service;

use App\Domain\DepartureKey;
use App\Domain\DepartureStatus;
use App\Domain\Moscow;
use App\Entity\Departure;
use App\Entity\ScheduleSlot;
use Doctrine\ORM\EntityManagerInterface;

/** Creates departures of the base timetable for all days open for booking. */
final readonly class ScheduleFiller
{
    public function __construct(
        private EntityManagerInterface $em,
        private SettingsProvider $settings,
        private Transaction $transaction,
    ) {
    }

    /** @return int number of new departures */
    public function fill(): int
    {
        return $this->transaction->exclusive(function (): int {
            $days = $this->settings->get()->openDays;
            $existing = $this->em->createQuery('SELECT d, v FROM App\Entity\Departure d JOIN d.vehicle v WHERE d.departsAt > :since')
                ->setParameter('since', new \DateTimeImmutable('-1 day'))->getResult();
            // A departure moved to a past date still owns its slot.
            $filled = array_fill_keys($this->em->getConnection()->fetchFirstColumn('SELECT slot_key FROM departure WHERE slot_key IS NOT NULL'), true);
            $keys = $busy = [];
            foreach ($existing as $departure) {
                /** @var Departure $departure */
                $keys[$departure->key()] = true;
                if (DepartureStatus::Cancelled !== $departure->status) {
                    $busy[$departure->vehicle->id][] = $departure->departsAt->getTimestamp();
                }
            }

            $created = 0;
            $now = new \DateTimeImmutable();
            $slots = $this->em->createQuery('SELECT s, v FROM App\Entity\ScheduleSlot s JOIN s.vehicle v ORDER BY s.time')->getResult();
            for ($i = 0; $i <= $days; ++$i) {
                $date = Moscow::today($i);
                foreach ($slots as $slot) {
                    /** @var ScheduleSlot $slot */
                    $key = new DepartureKey($date, $slot->direction->index(), $slot->transport->index(), $slot->time);
                    $at = $key->departsAt()->getTimestamp();
                    $gap = ($slot->vehicle->durationMinutes + $slot->vehicle->prepMinutes) * 60;
                    if (isset($filled[(string) $key]) || isset($keys[(string) $key]) || $key->departsAt() <= $now
                        || array_any($busy[$slot->vehicle->id] ?? [], static fn (int $other) => abs($other - $at) < $gap)) {
                        continue;
                    }
                    $departure = new Departure($slot->direction, $slot->vehicle, $date, $slot->time, $slot->seatLimit);
                    $departure->slotKey = (string) $key;
                    $this->em->persist($departure);
                    $busy[$slot->vehicle->id][] = $at;
                    ++$created;
                }
            }

            return $created;
        });
    }
}
