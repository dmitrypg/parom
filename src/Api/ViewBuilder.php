<?php

namespace App\Api;

use App\Domain\Actor;
use App\Domain\Availability;
use App\Domain\Moscow;
use App\Domain\Right;
use App\Entity\BoardingEvent;
use App\Entity\BoardingPoint;
use App\Entity\Client;
use App\Entity\Direction;
use App\Entity\LimitRule;
use App\Entity\Notification;
use App\Entity\NotificationTemplate;
use App\Entity\ScheduleTemplate;
use App\Entity\SeatHold;
use App\Entity\Settings;
use App\Entity\SiteDocument;
use App\Entity\Ticket;
use App\Entity\TransportType;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Exception\ApiException;
use App\Service\AvailabilityCalculator;
use App\Service\Captcha;
use App\Service\Notifier;
use App\Service\SettingsProvider;
use App\Service\SiteContent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** State of the administrator panel. The interface replaces its whole state with each response. */
final readonly class ViewBuilder
{
    private const int MAX_PERIOD_DAYS = 31;
    private const int LOG_ROWS = 500;

    public function __construct(
        private EntityManagerInterface $em,
        private AvailabilityCalculator $availability,
        private SettingsProvider $settings,
        private Notifier $notifier,
        private Captcha $captcha,
        private SiteContent $content,
        #[Autowire('%env(bool:APP_DEMO)%')]
        private bool $demo,
        #[Autowire('%env(int:NO_SHOW_MINUTES)%')]
        private int $noShowMinutes,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(Actor $actor, Payload $request): array
    {
        $settings = $this->settings->get();
        $date = $request->date('d');
        $direction = $request->direction();
        $transport = $request->transport();
        $rows = array_filter(
            $this->availability->forPeriod($date, $date),
            static fn (Availability $a) => $a->departure->direction->index() === $direction && $a->departure->transport->index() === $transport
                && $a->departure->status->isPublic(),
        );
        $directions = $this->em->getRepository(Direction::class)->findBy([], ['id' => 'ASC']);
        $transports = $this->em->getRepository(TransportType::class)->findBy([], ['id' => 'ASC']);
        $points = array_fill(0, \count($directions) * \count($transports), array_fill(0, \count(BoardingPoint::FIELDS), ''));
        foreach ($this->em->getRepository(BoardingPoint::class)->findAll() as $point) {
            $points[$point->index(\count($transports))] = $point->toList();
        }
        $view = [
            'preview' => $this->demo,
            'delivery' => $this->notifier->isDeliveryEnabled(),
            'captchaKey' => $this->captcha->clientKey(),
            'title' => $settings->ticketTitle,
            'max' => $settings->maxGroup,
            'close' => $settings->closeMinutes,
            'docs' => array_map(
                static fn (SiteDocument $d) => [$d->name, $d->url, $d->version],
                $this->em->getRepository(SiteDocument::class)->findBy([], ['position' => 'ASC']),
            ),
            'directions' => array_map(static fn (Direction $d) => ['name' => $d->name, 'from' => $d->from, 'to' => $d->to], $directions),
            'transports' => array_map(static fn (TransportType $t) => ['name' => $t->name, 'icon' => $t->iconUrl()], $transports),
            'points' => array_values($points),
            'email' => $actor->email ?? '',
            'role' => $actor->role?->label() ?? '',
            'rows' => array_map(static fn (Availability $a) => $a->toPublicArray(), array_values($rows)),
            'tickets' => [],
            'desk' => null,
        ];
        if ($actor->isAdmin() && $request->bool('desk')) {
            $view = $this->desk($actor, $request, $settings) + $view;
        }

        return $view;
    }

    /** @return array{desk: array<string, mixed>, tickets: list<array<string, mixed>>} */
    private function desk(Actor $actor, Payload $request, Settings $settings): array
    {
        $from = $request->date('d');
        $to = $request->has('end') ? $request->date('end') : $from;
        $days = (strtotime($to) - strtotime($from)) / 86400;
        ApiException::unless($days >= 0 && $days <= self::MAX_PERIOD_DAYS, 'Период от 1 до '.(self::MAX_PERIOD_DAYS + 1).' дней');
        $direction = $request->bool('allR') ? null : $request->direction();
        $transport = $request->bool('allV') ? null : $request->transport();

        $list = array_filter($this->availability->forPeriod($from, $to), static function (Availability $a) use ($actor, $direction, $transport) {
            $d = $a->departure;

            return (null === $direction || $d->direction->index() === $direction) && (null === $transport || $d->transport->index() === $transport)
                && $actor->covers($d);
        });
        $ids = array_keys($list);
        /** @var list<Ticket> $tickets */
        $tickets = $this->em->createQuery(
            'SELECT t, d, o FROM App\Entity\Ticket t JOIN t.departure d LEFT JOIN t.offer o WHERE d.id IN (:ids) ORDER BY t.id DESC',
        )->setParameter('ids', $ids)->getResult();
        $holds = $this->em->createQuery('SELECT h, d FROM App\Entity\SeatHold h JOIN h.departure d WHERE d.id IN (:ids) ORDER BY h.createdAt DESC, h.id DESC')
            ->setParameter('ids', $ids)->getResult();
        $events = $this->em->createQuery('SELECT e, t, d FROM App\Entity\BoardingEvent e JOIN e.ticket t JOIN t.departure d WHERE d.id IN (:ids) ORDER BY e.id DESC')
            ->setParameter('ids', $ids)->getResult();

        $desk = [
            'list' => array_map(static fn (Availability $a) => $a->toArray(), array_values($list)),
            'fleet' => array_map(static fn (Vehicle $v) => $v->toArray(), $this->em->getRepository(Vehicle::class)->findBy([], ['id' => 'ASC'])),
            'quota' => $settings->staffQuota,
            'release' => $settings->releaseMinutes,
            'limits' => $this->dayLimits(TransportType::class),
            'rules' => array_map(static fn (LimitRule $r) => [
                'id' => $r->id,
                'from' => $r->dateFrom,
                'to' => $r->dateTo,
                'r' => $r->direction?->index() ?? -1,
                'v' => $r->transport?->index() ?? -1,
                'limit' => $r->seatLimit,
            ], $this->em->getRepository(LimitRule::class)->findBy([], ['id' => 'ASC'])),
            'holds' => array_map(self::holdToArray(...), $holds),
            'events' => array_map(static fn (BoardingEvent $e) => [
                'actor' => $actor->nameOf($e->employee),
                'at' => Moscow::millis($e->createdAt),
                'kind' => $e->kind->label(),
                'ticket' => $e->ticket->number,
                'n' => $e->passengers,
                'key' => $e->ticket->departure->key(),
            ], $events),
            'sources' => $settings->sources,
            'records' => array_map(fn (Ticket $t) => array_diff_key($t->toArray(false), ['token' => true]) + [
                'issuer' => $t->issuer ? $actor->nameOf($t->issuer) : null,
                'at' => Moscow::millis($t->createdAt),
                'missable' => $t->canMissBoarding($this->noShowMinutes),
            ], $tickets),
            'rights' => $actor->rights(),
        ];

        $desk['templates'] = array_map(
            self::templateToArray(...),
            $this->em->getRepository(ScheduleTemplate::class)->findBy([], ['id' => 'ASC']),
        );
        $desk['messages'] = [];
        foreach ($this->em->getRepository(NotificationTemplate::class)->findAll() as $template) {
            $desk['messages'][$template->kind->label()] = $template->subject;
        }
        // Lists with emails and actions of other people are only for the sections that show them.
        $reports = $actor->can(Right::Reports);
        $people = $actor->can(Right::People);
        $desk['queue'] = !$reports && !$actor->can(Right::Config) ? [] : array_map(static fn (Notification $n) => [
            'id' => $n->id,
            'at' => Moscow::millis($n->createdAt),
            'kind' => $n->kind->label(),
            'to' => $n->recipient,
            'state' => $n->state->label(),
            'tries' => $n->tries,
        ], $this->em->getRepository(Notification::class)->findBy([], ['id' => 'DESC'], self::LOG_ROWS));
        $transports = $this->em->getRepository(TransportType::class)->count();
        $desk['staff'] = !$people ? [] : array_map(
            static fn (User $u) => self::employeeToArray($u, $transports),
            $this->em->createQuery('SELECT u, d FROM App\Entity\User u LEFT JOIN u.departure d WHERE u.role IS NOT NULL OR u.blocked = true ORDER BY u.email')->getResult(),
        );
        foreach ($people ? $this->em->getRepository(Client::class)->findBy(['blocked' => true], ['email' => 'ASC']) : [] as $client) {
            $desk['staff'][] = ['email' => $client->email, 'role' => '', 'blocked' => true, 'rights' => [], 'r' => -1, 'v' => -1, 'point' => -1, 'key' => ''];
        }
        $desk['site'] = $this->content->toEditor();
        $accounts = !$reports ? [] : $this->em->createQuery('SELECT c.email, c.createdAt FROM App\Entity\Client c ORDER BY c.id DESC')->setMaxResults(self::LOG_ROWS)->getResult();
        $desk['accounts'] = (object) array_combine(
            array_column($accounts, 'email'),
            array_map(Moscow::millis(...), array_column($accounts, 'createdAt')),
        );

        return [
            'desk' => $desk,
            'tickets' => array_map(static fn (Ticket $t) => $t->toArray(), $tickets),
            'day' => $settings->dayLimit,
            'dir' => $this->dayLimits(Direction::class),
            'user' => $settings->ticketsPerEmail,
            'trip' => $settings->ticketsPerDeparture,
            'open' => $settings->openDays,
            'log' => !$reports ? [] : array_map(
                static fn (array $row) => [strtotime($row['created_at'].' UTC') * 1000, $row['actor'], $row['action'], $row['object'], $row['details']],
                $this->em->getConnection()->fetchAllAssociative(
                    'SELECT created_at, actor, action, object, details FROM audit_log ORDER BY id DESC LIMIT '.self::LOG_ROWS,
                ),
            ),
        ];
    }

    /**
     * @param class-string<Direction|TransportType> $class
     *
     * @return list<int>
     */
    private function dayLimits(string $class): array
    {
        return array_map(static fn (Direction|TransportType $row) => $row->dayLimit, $this->em->getRepository($class)->findBy([], ['id' => 'ASC']));
    }

    /** @return array<string, mixed> values are in the format of the series form */
    private static function templateToArray(ScheduleTemplate $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'values' => [
                'name' => $template->name,
                'bus' => $template->vehicle->code,
                'days' => array_map(strval(...), $template->weekdays),
                'times' => implode(' ', $template->times),
                'cap' => (string) $template->capacity,
                'limit' => (string) $template->seatLimit,
                'quota' => (string) $template->staffQuota,
                'close' => (string) $template->closeMinutes,
                'release' => (string) $template->releaseMinutes,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function holdToArray(SeatHold $hold): array
    {
        return [
            'id' => $hold->id,
            'actor' => $hold->employee->email,
            'key' => $hold->departure->key(),
            'n' => $hold->seats,
            'initial' => $hold->requested,
            'spent' => $hold->spent,
            'expires' => Moscow::millis($hold->expiresAt),
            'reason' => $hold->reason,
            'status' => $hold->currentStatus()->label(),
        ];
    }

    /** @return array<string, mixed> */
    private static function employeeToArray(User $user, int $transports): array
    {
        return [
            'email' => $user->email,
            'role' => $user->role?->label() ?? '',
            'blocked' => $user->blocked,
            'rights' => $user->rights,
            'r' => $user->direction?->index() ?? -1,
            'v' => $user->transport?->index() ?? -1,
            'point' => $user->point?->index($transports) ?? -1,
            'key' => $user->departure?->key() ?? '',
        ];
    }
}
