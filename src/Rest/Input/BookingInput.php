<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BookingInput
{
    public function __construct(
        public int $departureId,
        #[Assert\Range(min: 1, max: 100)]
        public int $passengers,
        #[Assert\Length(max: 200)]
        #[OA\Property(description: 'Значение point из адреса страницы, если клиент пришёл по QR-коду с плаката. Незнакомое значение не учитывается')]
        public string $point = '',
    ) {
    }
}
