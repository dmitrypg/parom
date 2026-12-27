<?php

namespace App\Service;

use App\Domain\Actor;
use App\Domain\BoardingEventKind;
use App\Domain\DepartureKey;
use App\Domain\HoldStatus;
use App\Domain\Moscow;
use App\Domain\NotificationKind;
use App\Domain\Right;
use App\Domain\TicketStatus;
use App\Entity\BoardingEvent;
use App\Entity\BoardingPoint;
use App\Entity\Client;
use App\Entity\SeatHold;
use App\Entity\Settings;
use App\Entity\Ticket;
use App\Entity\User;
use App\Exception\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Uid\Uuid;

/** Life of a ticket. Every method must run inside App\Service\Transaction. */
final readonly class Booking
{
    public function __construct(
        private EntityManagerInterface $em,
        private DepartureFinder $departures,
        private AvailabilityCalculator $availability,
        private SettingsProvider $settings,
        private Notifier $notifier,
        #[Autowire('%env(int:NO_SHOW_MINUTES)%')]
        private int $noShowMinutes,
        #[Target('ticket_copy')]
        private RateLimiterFactoryInterface $copies,
        #[Target('ticket_move')]
        private RateLimiterFactoryInterface $moves,
    ) {
    }

    /** @param string $point ticket office from the QR code of a poster, or an empty string */
    public function book(Actor $actor, DepartureKey $key, int $passengers, string $point, string $requestId): Ticket
    {
        $email = $actor->client->email ?? throw new ApiException('Подтвердите почту кодом из письма');

        if ($ticket = $this->findProcessed($requestId, $email)) {
            return $ticket;
        }
        // Bookings for different dates run in parallel, so the client row makes them count each other.
        $this->em->getConnection()->fetchOne('SELECT id FROM client WHERE id = ? FOR UPDATE', [$actor->client->id]);
        $this->assertDailyBookings($email);
        $this->assertTicketsPerEmail($email, $key);

        return $this->place($email, $key, $passengers, $this->siteSource($point), $requestId, NotificationKind::Ticket);
    }

    /** Ticket made out by an employee, from common seats or from the employee's hold. */
    public function issue(Actor $actor, ?string $email, DepartureKey $key, int $passengers, string $source, string $requestId, ?string $holdId): Ticket
    {
        if ($ticket = $this->findProcessed($requestId, $email, $actor->email)) {
            return $ticket;
        }
        ApiException::unless(\in_array($source, $this->settings->get()->officeSources(), true), 'Выберите источник из списка');
        $departure = $this->departures->find($key);
        ApiException::unless($departure && $actor->covers($departure));
        $hold = null;
        if ($holdId) {
            $hold = $this->em->find(SeatHold::class, $holdId);
            ApiException::unless(
                $hold && $hold->employee->id === $actor->userId && $hold->departure === $departure
                && HoldStatus::Active === $hold->currentStatus() && $hold->seats >= $passengers,
                'Резерв недоступен',
            );
            $hold->seats -= $passengers;
            $hold->spent += $passengers;
            if (0 === $hold->seats) {
                $hold->status = HoldStatus::Spent;
            }
            $this->em->flush();
        }

        $this->assertTicketsPerEmail($email, $key);

        return $this->place($email, $key, $passengers, $source, $requestId, NotificationKind::Ticket, $this->employee($actor), $hold);
    }

    /** The passenger accepts the departure offered by an administrator. */
    public function acceptOffer(Actor $actor, Ticket $ticket, DepartureKey $key, string $requestId): Ticket
    {
        if ($processed = $this->findProcessed($requestId, $actor->email ?? '')) {
            return $processed;
        }
        ApiException::unless(
            $actor->owns($ticket) && $ticket->offer?->key() === (string) $key
            && TicketStatus::Valid === $ticket->status && $ticket->departure !== $ticket->offer,
            'Перенос недоступен',
        );
        $this->close($ticket, TicketStatus::Replaced);
        $this->em->flush();

        return $this->place($ticket->email, $key, $ticket->passengers, $ticket->source, $requestId, NotificationKind::Move);
    }

    /** The passenger or an employee chooses another departure. The new ticket has its own QR code. */
    public function rebook(Actor $actor, Ticket $ticket, DepartureKey $key, string $requestId): Ticket
    {
        $byEmployee = $actor->isEmployee();
        ApiException::unless($byEmployee ? $actor->covers($ticket->departure) : $actor->owns($ticket));
        if ($processed = $this->findProcessed($requestId, $ticket->email, $byEmployee ? $actor->email : null)) {
            return $processed;
        }
        ApiException::unless(null !== $ticket->changeableUntil($this->settings->get(), $byEmployee), 'Этот билет уже нельзя перенести');
        $target = $this->departures->find($key);
        ApiException::unless($target && $target !== $ticket->departure, 'Выберите другой рейс');
        ApiException::unless($target->direction === $ticket->departure->direction, 'При переносе направление не меняется');
        ApiException::unless(!$byEmployee || $actor->covers($target));
        // The seats of the current ticket are free before the limits of the new departure are checked.
        $this->close($ticket, TicketStatus::Replaced);
        $this->em->flush();
        $this->assertTicketsPerEmail($ticket->email, $key);

        $moved = $this->place(
            $ticket->email, $key, $ticket->passengers, $ticket->source, $requestId, NotificationKind::Move,
            $byEmployee ? $this->employee($actor) : null,
        );
        // After the other checks, so a refused move does not count.
        ApiException::unless($byEmployee || $this->moves->create($ticket->email)->consume()->isAccepted(), 'За сутки можно перенести билеты не больше 5 раз. Попробуйте завтра.');

        return $moved;
    }

    public function declineOffer(Actor $actor, Ticket $ticket): void
    {
        ApiException::unless($actor->owns($ticket) && null !== $ticket->offer);
        $ticket->offer = null;
    }

    public function offer(Actor $actor, Ticket $ticket, DepartureKey $key): void
    {
        $target = $this->departures->find($key);
        ApiException::unless(
            $actor->can(Right::Operations) && TicketStatus::Valid === $ticket->status && $target && $target !== $ticket->departure
            && !$this->availability->of($target)->closed,
            'Невозможный перенос',
        );
        // The seats of the current ticket will be free after the move, so they do not count.
        $ticket->status = TicketStatus::Replaced;
        $this->em->flush();
        ApiException::unless($this->availability->of($target)->free >= $ticket->passengers, 'Недостаточно мест для переноса');
        $ticket->status = TicketStatus::Valid;
        $ticket->offer = $target;
        ApiException::unless(null !== $ticket->email, 'У билета нет почты, предложить перенос нельзя');
        $this->notifier->notify($ticket->email, NotificationKind::Offer, $target, $ticket);
    }

    public function cancel(Actor $actor, Ticket $ticket): void
    {
        ApiException::unless($actor->can(Right::Operations) || $actor->owns($ticket));
        ApiException::unless(TicketStatus::Valid === $ticket->status, 'Отмена недоступна');
        ApiException::unless(
            $actor->isAdmin() || $ticket->departure->bookingClosesAt($this->settings->get()) > new \DateTimeImmutable(),
            'Рейс закрыт, отменить бронь нельзя',
        );
        $this->close($ticket, TicketStatus::Cancelled);
        $this->notifier->notifyTicketHolder($ticket, NotificationKind::Cancellation);
    }

    /** Frees the seats and ends the ticket. */
    public function close(Ticket $ticket, TicketStatus $status): void
    {
        $ticket->status = $status;
        $ticket->offer = null;
        $this->em->getConnection()->executeStatement('DELETE FROM occupied_seat WHERE ticket_id = ?', [$ticket->id]);
    }

    public function check(Actor $actor, string $token): Ticket
    {
        ApiException::unless($actor->isEmployee());
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['token' => $token]);
        // The reason is shown only for the departures of the employee.
        ApiException::unless($ticket && $actor->covers($ticket->departure), 'Билет не найден');
        ApiException::unless($ticket->status->isLive(), match ($ticket->status) {
            TicketStatus::Cancelled => 'Билет отменён',
            TicketStatus::Replaced => 'Билет заменён, у пассажира есть новый',
            default => 'Отмечена неявка, места освобождены',
        });

        return $ticket;
    }

    /** @param int $seenBoarded value on the screen of the employee, protects from a double scan */
    public function board(Actor $actor, string $token, int $passengers, int $seenBoarded): Ticket
    {
        $ticket = $this->check($actor, $token);
        $departure = $ticket->departure;
        ApiException::unless(
            $departure->isBoardingDay(),
            'Рейс не сегодня: '.new \DateTimeImmutable($departure->date)->format('d.m.Y').' в '.$departure->time.'. Посадку отметить нельзя.',
        );
        ApiException::unless(
            $ticket->boarded === $seenBoarded && $passengers > 0 && $ticket->boarded + $passengers <= $ticket->passengers,
            'Остаток изменился. Проверьте билет снова.',
        );
        $ticket->boarded += $passengers;
        $ticket->status = $ticket->boarded === $ticket->passengers ? TicketStatus::Used : TicketStatus::PartlyUsed;
        $this->em->persist(new BoardingEvent($ticket, BoardingEventKind::Boarded, $passengers, $this->employee($actor)));

        return $ticket;
    }

    /** Corrects a boarding that was marked by mistake. */
    public function undoBoarding(Actor $actor, Ticket $ticket): Ticket
    {
        ApiException::unless($actor->can(Right::Operations));
        ApiException::unless($ticket->boarded > 0 && $ticket->status->isLive(), 'По билету нет посадки');
        $this->em->persist(new BoardingEvent($ticket, BoardingEventKind::Undone, $ticket->boarded, $this->employee($actor)));
        $ticket->boarded = 0;
        $ticket->status = TicketStatus::Valid;

        return $ticket;
    }

    /** Frees the seats of passengers who did not come. */
    public function markAbsent(Actor $actor, Ticket $ticket, int $seenBoarded): void
    {
        ApiException::unless(
            $actor->covers($ticket->departure) && $ticket->status->isLive()
            && $ticket->boarded < $ticket->passengers && $ticket->boarded === $seenBoarded,
            'Проверьте остаток билета',
        );
        ApiException::unless($ticket->canMissBoarding($this->noShowMinutes), 'Неявку можно отметить через '.$this->noShowMinutes.' мин после отправления');
        $missed = $ticket->passengers - $ticket->boarded;
        $freed = \array_slice($ticket->seats, $ticket->boarded);
        $ticket->absent = $missed;
        $ticket->passengers = $ticket->boarded;
        $ticket->seats = \array_slice($ticket->seats, 0, $ticket->boarded);
        $ticket->offer = null;
        $ticket->status = $ticket->boarded ? TicketStatus::Used : TicketStatus::NoShow;
        foreach ($freed as $seat) {
            $this->em->getConnection()->delete('occupied_seat', ['departure_id' => $ticket->departure->id, 'seat' => $seat]);
        }
        $this->em->persist(new BoardingEvent($ticket, BoardingEventKind::NoShow, $missed, $this->employee($actor)));
        $this->notifier->notifyTicketHolder($ticket, NotificationKind::NoShow);
    }

    public function resend(Actor $actor, Ticket $ticket, string $token): void
    {
        ApiException::unless(
            $ticket->status->isLive()
            && ($actor->covers($ticket->departure) || $actor->owns($ticket) || hash_equals($ticket->token, $token)),
        );
        ApiException::unless(null !== $ticket->email, 'У билета нет почты');
        ApiException::unless($actor->isEmployee() || $this->copies->create($ticket->email)->consume()->isAccepted(), 'За сутки можно отправить не больше 3 копий билетов. Билет есть в разделе «Мои билеты».');
        $this->notifier->notifyTicketHolder($ticket, NotificationKind::Copy);
    }

    /** Repeated request with the same id: returns the ticket created by the first one. */
    private function findProcessed(string $requestId, ?string $email, ?string $issuerEmail = null): ?Ticket
    {
        $ticket = $this->em->getRepository(Ticket::class)->findOneBy(['requestId' => $requestId]);
        ApiException::unless(null === $ticket || ($ticket->email === $email && $ticket->issuer?->email === $issuerEmail), 'Запрос уже обработан');

        return $ticket;
    }

    /** The site cannot name another source, or its bookings get into the reports of the ticket offices. */
    private function siteSource(string $point): string
    {
        $known = \in_array($point, $this->settings->get()->officeSources(), true)
            || null !== $this->em->getRepository(BoardingPoint::class)->findOneBy(['name' => $point]);

        return '' !== $point && $known ? mb_substr(Settings::SITE.' · '.$point, 0, 60) : Settings::SITE;
    }

    private function employee(Actor $actor): User
    {
        return $this->em->getReference(User::class, $actor->userId);
    }

    /** A departure offered by an administrator is not checked: the passenger did not choose it. */
    private function assertTicketsPerEmail(?string $email, DepartureKey $key): void
    {
        if (null === $email) {
            return;
        }
        $settings = $this->settings->get();
        $departures = $this->em->createQuery(
            'SELECT d.id, COUNT(t.id) AS tickets FROM App\Entity\Ticket t JOIN t.departure d WHERE t.email = :email AND d.date = :date AND t.status IN (:live) GROUP BY d.id',
        )->setParameters(['email' => $email, 'date' => $key->date, 'live' => TicketStatus::LIVE])->getResult();
        $tickets = array_column($departures, 'tickets', 'id');
        ApiException::unless(array_sum($tickets) < $settings->ticketsPerEmail, 'Лимит бронирований на день исчерпан');
        ApiException::unless(
            ($tickets[$this->departures->find($key)?->id] ?? 0) < $settings->ticketsPerDeparture,
            'Лимит билетов на этот рейс исчерпан',
        );
    }

    /** Cancelled bookings count too, or a client could book and cancel without end. A moved ticket counts once. */
    private function assertDailyBookings(string $email): void
    {
        $count = $this->em->createQuery(
            'SELECT COUNT(t.id) FROM App\Entity\Ticket t WHERE t.email = :email AND t.issuer IS NULL AND t.createdAt >= :today AND t.status != :replaced',
        )->setParameters(['email' => $email, 'today' => Moscow::instant(Moscow::today(), '00:00'), 'replaced' => TicketStatus::Replaced])->getSingleScalarResult();
        ApiException::unless($count < $this->settings->get()->ticketsPerEmail, 'Сегодня вы забронировали максимум билетов, отменённые тоже считаются. Попробуйте завтра.');
    }

    private function place(
        ?string $email,
        DepartureKey $key,
        int $passengers,
        string $source,
        string $requestId,
        NotificationKind $kind,
        ?User $issuer = null,
        ?SeatHold $hold = null,
    ): Ticket {
        $settings = $this->settings->get();
        ApiException::unless($passengers >= 1 && $passengers <= $settings->maxGroup, 'Проверьте размер группы');

        $departure = $this->departures->find($key);
        $availability = $departure ? $this->availability->of($departure) : null;
        ApiException::unless($availability && $availability->free >= $passengers, 'Недостаточно мест. Выберите другой рейс.');

        $connection = $this->em->getConnection();
        $taken = $connection->fetchFirstColumn('SELECT seat FROM occupied_seat WHERE departure_id = ?', [$departure->id]);
        $seats = \array_slice(array_values(array_diff(range(1, $availability->capacity), $taken)), 0, $passengers);
        ApiException::unless(\count($seats) === $passengers, 'Недостаточно мест');

        $ticket = new Ticket();
        $ticket->number = strtoupper(substr(Uuid::v4()->toRfc4122(), 0, 13));
        $ticket->token = Uuid::v4()->toRfc4122();
        $ticket->requestId = $requestId;
        $ticket->email = $email;
        $ticket->client = null === $email ? null : $this->em->getRepository(Client::class)->findOneBy(['email' => $email]);
        $ticket->departure = $departure;
        $ticket->passengers = $passengers;
        $ticket->seats = $seats;
        $ticket->issuer = $issuer;
        $ticket->hold = $hold;
        $ticket->source = $source;
        $this->em->persist($ticket);
        $this->em->flush();
        foreach ($seats as $seat) {
            $connection->insert('occupied_seat', ['departure_id' => $departure->id, 'seat' => $seat, 'ticket_id' => $ticket->id]);
        }
        $this->notifier->notifyTicketHolder($ticket, $kind);

        return $ticket;
    }
}
