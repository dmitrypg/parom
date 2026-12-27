<?php

namespace App\Security;

use App\Domain\Actor;
use App\Domain\DepartureStatus;
use App\Entity\Departure;
use App\Entity\SeatHold;
use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/** Limits EasyAdmin lists and cards to the assignment of an employee. Administrators keep the full lists. */
final readonly class EasyAdminScope
{
    public function __construct(
        private ActorProvider $actors,
        private Security $security,
        private EntityManagerInterface $em,
    ) {
    }

    public function actor(): Actor
    {
        return $this->actors->create($this->security->getUser());
    }

    public function user(): ?User
    {
        $id = $this->actor()->userId;

        return null === $id ? null : $this->em->find(User::class, $id);
    }

    public function seesAll(): bool
    {
        return $this->actor()->isAdmin();
    }

    public function covers(?Departure $departure): bool
    {
        return $departure instanceof Departure && $this->actor()->covers($departure);
    }

    public function visibleDeparture(?Departure $departure): bool
    {
        return $this->covers($departure) && ($this->seesAll() || DepartureStatus::Draft !== $departure->status);
    }

    public function visibleTicket(?Ticket $ticket): bool
    {
        return $ticket instanceof Ticket && $this->covers($ticket->departure);
    }

    public function visibleHold(?SeatHold $hold): bool
    {
        if (!$hold instanceof SeatHold || !$this->covers($hold->departure)) {
            return false;
        }

        return $this->seesAll() || $hold->employee->id === $this->actor()->userId;
    }

    public function limitDepartures(QueryBuilder $query, string $alias): void
    {
        if ($this->seesAll()) {
            return;
        }
        $user = $this->user();
        if (!$user instanceof User) {
            $query->andWhere('1 = 0');

            return;
        }
        $query->andWhere($alias.'.status != :staffDraft')->setParameter('staffDraft', DepartureStatus::Draft);
        if (null !== $user->direction) {
            $query->andWhere($alias.'.direction = :staffDirection')->setParameter('staffDirection', $user->direction);
        }
        if (null !== $user->transport) {
            $query->andWhere($alias.'.transport = :staffTransport')->setParameter('staffTransport', $user->transport);
        }
        if (null !== $user->point) {
            $query->andWhere($alias.'.direction = :staffPointDirection')->setParameter('staffPointDirection', $user->point->direction);
            $query->andWhere($alias.'.transport = :staffPointTransport')->setParameter('staffPointTransport', $user->point->transport);
        }
        if (null !== $user->departure) {
            $query->andWhere($alias.' = :staffDeparture')->setParameter('staffDeparture', $user->departure);
        }
    }
}
