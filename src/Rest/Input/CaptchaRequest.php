<?php

namespace App\Rest\Input;

use App\Domain\CaptchaPurpose;
use OpenApi\Attributes as OA;

final readonly class CaptchaRequest
{
    public function __construct(
        #[OA\Property(description: 'code: код на почту клиента, password: вход сотрудника')]
        public CaptchaPurpose $purpose = CaptchaPurpose::Code,
    ) {
    }
}
