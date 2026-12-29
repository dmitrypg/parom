<?php

namespace App\EventListener;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Transport\Transports;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;

/**
 * An SMTP server closes an idle connection with the code 421. The next letter would fail on it
 * and wait for a retry, and a login code is valid for 5 minutes only.
 */
#[AsEventListener]
final readonly class CloseIdleMailConnectionListener
{
    public function __construct(
        #[Autowire(service: 'mailer.transports')]
        private Transports $transports,
    ) {
    }

    public function __invoke(WorkerRunningEvent $event): void
    {
        if ($event->isWorkerIdle()) {
            $this->transports->close();
        }
    }
}
