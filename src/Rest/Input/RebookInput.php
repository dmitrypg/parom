<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;

final readonly class RebookInput
{
    public function __construct(
        #[OA\Property(description: 'Новый рейс в том же направлении')]
        public int $departureId,
    ) {
    }
}
