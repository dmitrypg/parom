<?php

namespace App\Service;

use App\Domain\Actor;
use App\Domain\DepartureKey;
use App\Domain\HoldStatus;
use App\Domain\NotificationKind;
use App\Domain\Right;
use App\Entity\SeatHold;
use App\Entity\User;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Seats held by employees. Every method must run inside App\Service\Transaction. */
final readonly class Holds
{
    private const int MAX_PENDING = 5;

    public function __construct(
        private EntityManagerInterface $em,
        private DepartureFinder $departures,
        private AvailabilityCalculator $availability,
        private SettingsProvider $settings,
        private Notifier $notifier,
    ) {
    }

    public function request(Actor $actor, DepartureKey $key, int $seats, \DateTimeImmutable $until, string $reason): SeatHold
    {
        $departure = $this->departures->find($key);
        ApiException::unless($departure && $actor->covers($departure) && $seats > 0, 'Резерв недоступен');
        $availability = $this->availability->of($departure);
        ApiException::unless(!$availability->closed, 'Резерв недоступен');
        // Also for a request over the quota: an administrator cannot approve more seats than the departure has.
        ApiException::unless($availability->free >= $seats, 'Недостаточно мест');

        $hold = new SeatHold();
        $hold->id = Uuid::v7()->toRfc4122();
        $hold->employee = $this->em->getReference(User::class, $actor->userId);
        $hold->departure = $departure;
        $hold->seats = $hold->requested = $seats;
        $hold->wantedUntil = $until;
        $hold->reason = $reason;
        $hold->refreshExpiry($this->settings->get());
        ApiException::unless($hold->expiresAt > new \DateTimeImmutable(), 'Срок резерва истёк');

        $spent = $pending = 0;
        foreach ($this->em->getRepository(SeatHold::class)->findBy(['employee' => $actor->userId, 'departure' => $departure]) as $own) {
            $status = $own->currentStatus();
            $spent += $own->spent + (HoldStatus::Active === $status ? $own->seats : 0);
            $pending += HoldStatus::Pending === $status ? 1 : 0;
        }
        ApiException::unless($pending < self::MAX_PENDING, 'Дождитесь решения по предыдущим запросам');

        if ($spent + $seats > $availability->quota) {
            ApiException::unless('' !== $reason, 'Укажите причину превышения квоты');
            $hold->status = HoldStatus::Pending;
            $admins = $this->em->createQuery("SELECT u.email FROM App\Entity\User u WHERE u.role IN ('owner', 'admin') AND u.blocked = false AND u.deleted = false")->getSingleColumnResult();
            foreach ($admins as $email) {
                $this->notifier->notify($email, NotificationKind::Request, $departure, info: $reason);
            }
        } else {
            $hold->status = HoldStatus::Active;
        }
        $this->em->persist($hold);

        return $hold;
    }

    public function decide(Actor $actor, SeatHold $hold, bool $approve): SeatHold
    {
        ApiException::unless($actor->can(Right::Operations) && HoldStatus::Pending === $hold->currentStatus(), 'Запрос недоступен');
        if ($approve) {
            ApiException::unless(
                $hold->employee->covers($hold->departure)
                && $this->availability->of($hold->departure)->free >= $hold->seats,
                'Недостаточно мест',
            );
        }
        $hold->status = $approve ? HoldStatus::Active : HoldStatus::Rejected;
        $hold->decidedBy = $this->em->getReference(User::class, $actor->userId);
        $this->notifier->notify($hold->employee->email, NotificationKind::Decision, $hold->departure, info: $hold->status->label());

        return $hold;
    }

    public function release(Actor $actor, SeatHold $hold): void
    {
        $status = $hold->currentStatus();
        ApiException::unless($status->isOpen(), 'Резерв уже закрыт');
        ApiException::unless($actor->can(Right::Operations) || $hold->employee->id === $actor->userId);
        // A pending request holds no seats, so there is nothing to release.
        $hold->status = HoldStatus::Pending === $status ? HoldStatus::Cancelled : HoldStatus::Released;
    }

    /** @return int number of expired holds */
    public function expire(): int
    {
        $holds = $this->em->createQuery('SELECT h, d FROM App\Entity\SeatHold h JOIN h.departure d WHERE h.status IN (:open) AND h.expiresAt <= :now')
            ->setParameters(['open' => [HoldStatus::Active->value, HoldStatus::Pending->value], 'now' => new \DateTimeImmutable()])
            ->getResult();
        foreach ($holds as $hold) {
            $hold->status = HoldStatus::Expired;
            $this->notifier->notify($hold->employee->email, NotificationKind::HoldExpired, $hold->departure);
        }

        return \count($holds);
    }
}
