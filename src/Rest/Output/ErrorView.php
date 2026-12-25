<?php

namespace App\Rest\Output;

use OpenApi\Attributes as OA;

final readonly class ErrorView
{
    /** @param array<string, string> $violations */
    public function __construct(
        #[OA\Property(example: 'Недостаточно мест. Выберите другой рейс.')]
        public string $error,
        #[OA\Property(description: 'Ошибки полей при ответе 422')]
        public array $violations = [],
    ) {
    }
}
