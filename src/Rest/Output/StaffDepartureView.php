<?php

namespace App\Rest\Output;

use App\Domain\Availability;
use OpenApi\Attributes as OA;

final readonly class StaffDepartureView
{
    public function __construct(
        public DepartureInfo $departure,
        public VehicleInfo $vehicle,
        public int $capacity,
        public int $seatLimit,
        public int $freeSeats,
        public bool $bookingOpen,
        #[OA\Property(description: 'Мест в билетах')]
        public int $soldSeats,
        #[OA\Property(description: 'Мест в резервах')]
        public int $heldSeats,
        public int $staffQuota,
        public int $closeMinutes,
        public int $releaseMinutes,
    ) {
    }

    public static function from(Availability $a): self
    {
        return new self(
            DepartureInfo::from($a->departure), VehicleInfo::from($a->departure->vehicle), $a->capacity, $a->limit, $a->free, !$a->closed,
            $a->used, $a->held, $a->quota, $a->closeMinutes, $a->releaseMinutes,
        );
    }
}
