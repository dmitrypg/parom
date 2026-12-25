<?php

namespace App\Rest\Output;

use App\Entity\BoardingPoint;
use OpenApi\Attributes as OA;

final readonly class BoardingPointView
{
    public function __construct(
        public int $id,
        public Reference $direction,
        public Reference $transport,
        public string $name,
        public string $address,
        #[OA\Property(description: 'Как добраться')]
        public string $directions,
        #[OA\Property(description: 'Адрес парковки')]
        public string $parking,
        public string $parkingHours,
        #[OA\Property(description: 'Расстояние от парковки')]
        public string $distance,
        public string $entrance,
        public string $photo,
        public string $parkingPhoto,
    ) {
    }

    public static function from(BoardingPoint $p): self
    {
        return new self($p->id, Reference::from($p->direction), Reference::from($p->transport), ...$p->toList());
    }
}
