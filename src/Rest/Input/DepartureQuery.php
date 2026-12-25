<?php

namespace App\Rest\Input;

use App\Entity\Direction;
use App\Entity\TransportType;
use App\Rest\Validator\KnownRow;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DepartureQuery
{
    public function __construct(
        #[Assert\NotBlank, Assert\Date]
        public string $date,
        #[KnownRow(Direction::class, 'Направление не найдено.')]
        public ?int $directionId = null,
        #[KnownRow(TransportType::class, 'Вид транспорта не найден.')]
        public ?int $transportId = null,
    ) {
    }
}
