<?php

namespace App\Rest\Input;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PasswordLogin
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
        public string $email,
        #[Assert\NotBlank, Assert\Length(max: 128)]
        #[\SensitiveParameter]
        public string $password,
        #[Assert\Valid]
        public CaptchaAnswer $captcha,
    ) {
    }
}
