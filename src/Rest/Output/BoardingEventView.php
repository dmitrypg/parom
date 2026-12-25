<?php

namespace App\Rest\Output;

use App\Domain\Actor;
use App\Domain\BoardingEventKind;
use App\Entity\BoardingEvent;
use OpenApi\Attributes as OA;

final readonly class BoardingEventView
{
    public function __construct(
        public int $id,
        public BoardingEventKind $kind,
        public string $ticketNumber,
        public int $departureId,
        public int $passengers,
        #[OA\Property(description: 'Адрес коллеги скрыт частично')]
        public string $employee,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    public static function from(BoardingEvent $e, Actor $actor): self
    {
        return new self($e->id, $e->kind, $e->ticket->number, $e->ticket->departure->id, $e->passengers, $actor->nameOf($e->employee), $e->createdAt);
    }
}
