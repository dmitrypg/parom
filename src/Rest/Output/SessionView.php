<?php

namespace App\Rest\Output;

use OpenApi\Attributes as OA;

final readonly class SessionView
{
    public function __construct(
        #[OA\Property(description: 'Передавайте в заголовке Authorization: Bearer')]
        public string $token,
        public int $expiresIn,
    ) {
    }
}
