<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BoardInput
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 36)]
        #[OA\Property(description: 'Содержимое QR-кода')]
        public string $token,
        #[Assert\Range(min: 1, max: 100000)]
        #[OA\Property(description: 'Сколько человек проходит сейчас')]
        public int $passengers,
        #[Assert\Range(min: 0, max: 100000)]
        #[OA\Property(description: 'Сколько уже прошло по данным экрана. Защищает от двойного сканирования')]
        public int $seenBoarded,
    ) {
    }
}
