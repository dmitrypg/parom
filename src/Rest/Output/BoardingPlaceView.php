<?php

namespace App\Rest\Output;

use App\Entity\BoardingPoint;
use OpenApi\Attributes as OA;

/** Boarding point inside a direction, so the direction and the transport are not repeated. */
final readonly class BoardingPlaceView
{
    public function __construct(
        public int $id,
        public string $name,
        public string $address,
        #[OA\Property(description: 'Как добраться')]
        public string $directions,
        #[OA\Property(description: 'Адрес парковки')]
        public string $parking,
        public string $parkingHours,
        #[OA\Property(description: 'Расстояние от парковки')]
        public string $distance,
        #[OA\Property(description: 'Как пройти от парковки')]
        public string $entrance,
        public string $photo,
        public string $parkingPhoto,
    ) {
    }

    public static function from(BoardingPoint $p): self
    {
        return new self($p->id, ...$p->toList());
    }
}
