<?php

namespace App\Rest\Output;

use App\Domain\DepartureStatus;
use App\Entity\Departure;
use OpenApi\Attributes as OA;

/** Departure without the number of seats. */
readonly class DepartureInfo
{
    public function __construct(
        public int $id,
        #[OA\Property(description: 'День отправления по Москве', format: 'date')]
        public string $date,
        #[OA\Property(description: 'Время отправления по Москве', example: '09:00')]
        public string $time,
        public \DateTimeImmutable $departsAt,
        public Reference $direction,
        public Reference $transport,
        public DepartureStatus $status,
    ) {
    }

    public static function from(Departure $d): self
    {
        return new self($d->id, $d->date, $d->time, $d->departsAt, Reference::from($d->direction), Reference::from($d->transport), $d->status);
    }
}
