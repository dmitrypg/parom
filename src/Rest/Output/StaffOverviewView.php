<?php

namespace App\Rest\Output;

use OpenApi\Attributes as OA;

final readonly class StaffOverviewView
{
    public function __construct(
        #[OA\Property(description: 'Мест на судах по всем рейсам, кроме отменённых')]
        public int $capacity,
        #[OA\Property(description: 'Действующих билетов, в том числе погашенных')]
        public int $tickets,
        #[OA\Property(description: 'Мест в билетах')]
        public int $soldSeats,
        #[OA\Property(description: 'Мест в резервах')]
        public int $heldSeats,
        #[OA\Property(description: 'Прошли посадку')]
        public int $boarded,
        #[OA\Property(description: 'Не явились')]
        public int $absent,
        public int $cancelledDepartures,
        #[OA\Property(description: 'Свои резервы на согласовании')]
        public int $pendingHolds,
    ) {
    }
}
