<?php

namespace App\Rest\Output;

use App\Domain\Availability;
use OpenApi\Attributes as OA;

final readonly class DepartureView
{
    public function __construct(
        public DepartureInfo $departure,
        #[OA\Property(description: 'Мест к продаже')]
        public int $seatLimit,
        #[OA\Property(description: 'Свободно с учётом всех лимитов')]
        public int $freeSeats,
        public bool $bookingOpen,
    ) {
    }

    public static function from(Availability $a): self
    {
        return new self(DepartureInfo::from($a->departure), $a->limit, $a->free, !$a->closed);
    }
}
