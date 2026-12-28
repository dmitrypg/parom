<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CodeLogin
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
        public string $email,
        #[Assert\NotBlank, Assert\Length(max: 10)]
        #[OA\Property(description: 'Код из письма', example: '123456')]
        public string $code,
    ) {
    }
}
