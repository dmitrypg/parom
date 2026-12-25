<?php

namespace App\Rest\Input;

use App\Domain\Portal;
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
        #[Assert\Choice(choices: [Portal::Passenger, Portal::Staff])]
        #[OA\Property(description: 'staff: второй шаг входа администратора')]
        public Portal $portal = Portal::Passenger,
    ) {
    }
}
