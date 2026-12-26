<?php

namespace App\Rest\Output;

use App\Domain\Actor;
use App\Domain\HoldStatus;
use App\Entity\SeatHold;
use OpenApi\Attributes as OA;

final readonly class HoldView
{
    public function __construct(
        public string $id,
        public DepartureInfo $departure,
        public string $employee,
        #[OA\Property(description: 'Осталось мест в резерве')]
        public int $seats,
        #[OA\Property(description: 'Запрошено')]
        public int $requested,
        #[OA\Property(description: 'Оформлено в билеты')]
        public int $spent,
        public HoldStatus $status,
        public \DateTimeImmutable $expiresAt,
        public string $reason,
        public ?string $decidedBy,
    ) {
    }

    public static function from(SeatHold $h, Actor $actor): self
    {
        return new self(
            $h->id, DepartureInfo::from($h->departure), $h->employee->email, $h->seats, $h->requested, $h->spent,
            $h->currentStatus(), $h->expiresAt, $h->reason, $h->decidedBy ? $actor->nameOf($h->decidedBy) : null,
        );
    }
}
