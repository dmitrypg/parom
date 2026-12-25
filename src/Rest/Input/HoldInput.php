<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class HoldInput
{
    public function __construct(
        public int $departureId,
        #[Assert\Range(min: 1, max: 100000)]
        public int $seats,
        #[OA\Property(description: 'До какого времени держать места')]
        public \DateTimeImmutable $until,
        #[Assert\Length(max: 500)]
        #[OA\Property(description: 'Обязательна при превышении квоты')]
        public string $reason = '',
    ) {
    }
}
