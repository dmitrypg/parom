<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CodeRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
        public string $email,
        #[Assert\Valid]
        public CaptchaAnswer $captcha,
        #[Assert\Valid]
        #[OA\Property(description: 'Обязательно при первом входе')]
        public ?ConsentInput $consent = null,
    ) {
    }
}
