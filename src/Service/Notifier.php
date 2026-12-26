<?php

namespace App\Service;

use App\Domain\NotificationKind;
use App\Entity\Departure;
use App\Entity\Notification;
use App\Entity\NotificationTemplate;
use App\Entity\Ticket;
use App\Entity\User;
use App\Message\SendNotification;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/** The queue is in the same database, so a message is saved only together with the operation. */
final readonly class Notifier
{
    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
        #[Autowire('%env(MAILER_DSN)%')]
        private string $mailerDsn,
    ) {
    }

    public function isDeliveryEnabled(): bool
    {
        return !str_starts_with($this->mailerDsn, 'null:');
    }

    public function notify(string $email, NotificationKind $kind, ?Departure $departure = null, ?Ticket $ticket = null, string $info = ''): void
    {
        $notification = new Notification();
        $notification->id = Uuid::v7()->toRfc4122();
        $notification->recipient = $email;
        $notification->kind = $kind;
        $notification->subject = $this->em->find(NotificationTemplate::class, $kind)->subject ?? $kind->label();
        $notification->departure = $departure;
        $notification->ticket = $ticket;
        $notification->info = mb_substr($info, 0, 500);
        $this->em->persist($notification);

        if ($this->isDeliveryEnabled()) {
            $this->bus->dispatch(new SendNotification($notification->id));
        }
    }

    public function notifyTicketHolder(Ticket $ticket, NotificationKind $kind, string $info = ''): void
    {
        if (null !== $ticket->email) {
            $this->notify($ticket->email, $kind, $ticket->departure, $ticket, $info);
        }
    }

    /** Notifies the employees assigned to the departure. */
    public function notifyTeam(Departure $departure, NotificationKind $kind): void
    {
        foreach ($this->em->createQuery("SELECT u FROM App\Entity\User u WHERE u.role IN ('staff', 'admin') AND u.deleted = false")->getResult() as $user) {
            /** @var User $user */
            if ($user->covers($departure)) {
                $this->notify($user->email, $kind, $departure);
            }
        }
    }
}
