<?php

namespace App\Rest\Input;

use App\Entity\Direction;
use App\Entity\TransportType;
use App\Rest\Validator\KnownRow;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PeriodQuery
{
    public function __construct(
        #[Assert\NotBlank, Assert\Date]
        public string $from,
        #[Assert\NotBlank, Assert\Date]
        #[OA\Property(description: 'Не более 32 дней вместе с первым')]
        public string $to,
        #[KnownRow(Direction::class, 'Направление не найдено.')]
        public ?int $directionId = null,
        #[KnownRow(TransportType::class, 'Вид транспорта не найден.')]
        public ?int $transportId = null,
    ) {
    }
}
