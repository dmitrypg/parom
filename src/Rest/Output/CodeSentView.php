<?php

namespace App\Rest\Output;

use OpenApi\Attributes as OA;

final readonly class CodeSentView
{
    public function __construct(
        #[OA\Property(description: 'Код передаётся только в тестовом режиме без отправки писем')]
        public ?string $code,
    ) {
    }
}
