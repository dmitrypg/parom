<?php

namespace App\Service;

use App\Domain\Moscow;
use App\Domain\NotificationKind;
use App\Domain\TicketStatus;
use App\Entity\Ticket;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsCronTask;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/** Background tasks. They run while "messenger:consume scheduler_default" works. */
final readonly class Maintenance
{
    public function __construct(
        private Connection $connection,
        private Transaction $transaction,
        private Holds $holds,
        private ScheduleFiller $filler,
        private EntityManagerInterface $em,
        private Notifier $notifier,
        #[Autowire('%env(int:TICKET_RETENTION_DAYS)%')]
        private int $retentionDays,
    ) {
    }

    #[AsPeriodicTask('1 minute')]
    public function expireHolds(): void
    {
        // Check first: the exclusive transaction stops bookings for a moment.
        $expired = $this->connection->fetchOne("SELECT 1 FROM seat_hold WHERE status IN ('active', 'pending') AND expires_at <= ? LIMIT 1", [self::ago('now')]);
        if ($expired) {
            $this->transaction->exclusive($this->holds->expire(...));
        }
    }

    #[AsCronTask('5 0 * * *', timezone: 'Europe/Moscow')]
    public function fillSchedule(): void
    {
        $this->filler->fill();
    }

    /** Letters about the trips of the next day. The check of sent letters makes a second run safe. */
    #[AsCronTask('0 18 * * *', timezone: 'Europe/Moscow')]
    public function remind(): void
    {
        $tickets = $this->em->createQuery(
            'SELECT t, d FROM App\Entity\Ticket t JOIN t.departure d
             WHERE d.date = :date AND t.status = :valid AND t.email IS NOT NULL AND NOT EXISTS (
                 SELECT n.id FROM App\Entity\Notification n WHERE n.ticket = t AND n.kind = :kind AND n.departure = d
             )',
        )->setParameters(['date' => Moscow::today(1), 'valid' => TicketStatus::Valid->value, 'kind' => NotificationKind::Reminder->value])->getResult();
        foreach ($tickets as $ticket) {
            /** @var Ticket $ticket */
            $this->notifier->notifyTicketHolder($ticket, NotificationKind::Reminder);
        }
        $this->em->flush();
    }

    /** The seats and the numbers stay for the reports, the emails of the passengers do not. */
    #[AsCronTask('30 3 * * *', timezone: 'Europe/Moscow')]
    public function forgetPassengers(): void
    {
        $before = Moscow::today(-max(1, $this->retentionDays));
        $this->connection->executeStatement(
            "UPDATE notification n SET recipient = '' FROM ticket t JOIN departure d ON d.id = t.departure_id WHERE t.id = n.ticket_id AND d.service_date < ? AND n.recipient <> ''",
            [$before],
        );
        $this->connection->executeStatement(
            'UPDATE ticket t SET email = NULL, client_id = NULL FROM departure d WHERE d.id = t.departure_id AND d.service_date < ? AND t.email IS NOT NULL',
            [$before],
        );
    }

    #[AsPeriodicTask('1 hour')]
    public function cleanUp(): void
    {
        $this->connection->executeStatement('DELETE FROM user_session WHERE expires_at < ?', [self::ago('now')]);
        $this->connection->executeStatement('DELETE FROM captcha_challenge WHERE expires_at < ?', [self::ago('now')]);
        $this->connection->executeStatement('DELETE FROM login_code WHERE created_at < ?', [self::ago('-1 hour')]);
        $this->connection->executeStatement('DELETE FROM error_log WHERE created_at < ?', [self::ago('-90 days')]);
        $this->connection->executeStatement('DELETE FROM processed_operation WHERE created_at < ?', [self::ago('-7 days')]);
    }

    private static function ago(string $shift): string
    {
        return gmdate('Y-m-d H:i:s', strtotime($shift));
    }
}
