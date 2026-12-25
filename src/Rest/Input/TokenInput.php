<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class TokenInput
{
    public function __construct(
        #[Assert\NotBlank, Assert\Length(max: 36)]
        #[OA\Property(description: 'Содержимое QR-кода')]
        public string $token,
    ) {
    }
}
