<?php

namespace App\MessageHandler;

use App\Domain\ContactPlace;
use App\Domain\NotificationKind;
use App\Domain\NotificationState;
use App\Entity\BoardingPoint;
use App\Entity\Notification;
use App\Message\SendNotification;
use App\Service\SettingsProvider;
use App\Service\SiteContent;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
final readonly class SendNotificationHandler
{
    /** Four modules of the code, as the QR standard requires. */
    private const int QR_MARGIN = 70;

    public function __construct(
        private EntityManagerInterface $em,
        private MailerInterface $mailer,
        #[Autowire('%env(MAIL_FROM)%')]
        private string $from,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $siteUrl,
        private SettingsProvider $settings,
        private SiteContent $content,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(SendNotification $message): void
    {
        $notification = $this->em->find(Notification::class, $message->notificationId);
        if (!$notification || NotificationState::Sent === $notification->state) {
            return;
        }
        if ($this->isOutdated($notification)) {
            $notification->state = NotificationState::Skipped;
            $this->clearCode($notification);
            $this->em->flush();

            return;
        }

        ++$notification->tries;
        try {
            $this->mailer->send($this->compose($notification));
        } catch (TransportExceptionInterface $e) {
            $notification->state = NotificationState::Failed;
            $this->em->flush();
            // Messenger logs a failed attempt as a warning, and the error log keeps only errors.
            $this->logger->error('Письмо {id} ({kind}) не ушло, попытка {try}: {reason}', ['id' => $notification->id, 'kind' => $notification->kind->value, 'try' => $notification->tries, 'reason' => $e->getMessage()]);
            throw $e;
        }
        $notification->state = NotificationState::Sent;
        $this->clearCode($notification);
        $this->em->flush();
    }

    private function isOutdated(Notification $notification): bool
    {
        $lifetime = NotificationKind::LoginCode === $notification->kind ? '-5 minutes' : '-1 day';

        return $notification->createdAt < new \DateTimeImmutable($lifetime)
            || ($notification->kind->carriesTicket() && !$notification->ticket?->status->isLive());
    }

    private function clearCode(Notification $notification): void
    {
        if (NotificationKind::LoginCode === $notification->kind) {
            $notification->info = '';
        }
    }

    private function compose(Notification $notification): Email
    {
        $email = new Email()->from($this->from)->to($notification->recipient)->subject($notification->subject);
        $settings = $this->settings->get();
        $lines = [$settings->mailIntro, $notification->subject, $notification->info];
        if ($departure = $notification->departure) {
            $lines[] = \sprintf(
                '%s, %s, %s в %s (МСК)',
                $departure->direction->name,
                $departure->transport->name,
                implode('.', array_reverse(explode('-', $departure->date))),
                $departure->time,
            );
            $point = $this->em->getRepository(BoardingPoint::class)->findOneBy(['direction' => $departure->direction, 'transport' => $departure->transport]);
            if ($point) {
                $lines[] = 'Посадка: '.$point->name.', '.$point->address;
            }
        }
        if ($ticket = $notification->ticket) {
            $lines[] = \sprintf('Билет %s, %s', $ticket->number, mb_strtolower($ticket->status->label()));
            if ($notification->kind->carriesTicket()) {
                $lines[] = 'Места: '.implode(', ', $ticket->seats);
                $lines[] = 'QR-код для посадки во вложении.';
                $email->attach(new PngWriter()->write(new QrCode($ticket->token, errorCorrectionLevel: ErrorCorrectionLevel::Medium, size: 500, margin: self::QR_MARGIN))->getString(), 'ticket.png', 'image/png');
            }
        }

        if (NotificationKind::Offer === $notification->kind) {
            $lines[] = 'Мы предлагаем перенести поездку на этот рейс.';
            $lines[] = 'Чтобы согласиться или отказаться, откройте «Мои билеты»: '.rtrim($this->siteUrl, '/').'/tickets';
            $lines[] = 'Пока вы не ответили, действует прежний билет. Место на новом рейсе за вами не закреплено.';
        }
        $lines[] = $settings->mailSignature;
        foreach ($this->content->contacts(ContactPlace::Footer) as $contact) {
            $lines[] = implode(' · ', array_filter([$contact->title, $contact->value, $contact->hours]));
        }

        $lines = array_filter($lines);
        $paragraphs = array_map(static fn (string $line): string => '<p>'.nl2br(htmlspecialchars($line)).'</p>', $lines);

        return $email
            ->text(implode("\n", $lines))
            ->html('<!DOCTYPE html><html lang="ru"><body>'.implode('', $paragraphs).'</body></html>');
    }
}
