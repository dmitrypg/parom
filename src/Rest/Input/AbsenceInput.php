<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class AbsenceInput
{
    public function __construct(
        #[Assert\Range(min: 0, max: 100000)]
        #[OA\Property(description: 'Сколько уже прошло по данным экрана')]
        public int $seenBoarded,
    ) {
    }
}
