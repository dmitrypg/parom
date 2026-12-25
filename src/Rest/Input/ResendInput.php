<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ResendInput
{
    public function __construct(
        #[Assert\Length(max: 36)]
        #[OA\Property(description: 'Содержимое QR-кода. Нужно без входа')]
        public string $token = '',
    ) {
    }
}
