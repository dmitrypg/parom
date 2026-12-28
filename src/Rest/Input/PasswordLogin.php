<?php

namespace App\Rest\Input;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PasswordLogin
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email,
        #[Assert\NotBlank]
        #[Assert\Length(max: 128)]
        #[\SensitiveParameter]
        public string $password,
        #[Assert\Valid]
        public CaptchaAnswer $captcha,
    ) {
    }
}
