<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CaptchaAnswer
{
    public function __construct(
        #[Assert\NotBlank, Assert\Uuid]
        public string $id,
        #[Assert\NotBlank, Assert\Length(max: 4000)]
        #[OA\Property(description: 'Четыре цифры с картинки или токен SmartCaptcha', example: '2753')]
        public string $answer,
    ) {
    }
}
