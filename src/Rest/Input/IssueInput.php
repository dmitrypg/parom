<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class IssueInput
{
    public function __construct(
        public int $departureId,
        #[Assert\Range(min: 1, max: 100)]
        public int $passengers,
        #[Assert\Email, Assert\Length(max: 180)]
        #[OA\Property(description: 'Без почты билет показываем на экране или печатаем')]
        public ?string $email = null,
        #[OA\Property(description: 'Пассажир согласен на обработку почты. Обязательно, если почта указана')]
        public bool $consent = false,
        #[Assert\NotBlank, Assert\Length(max: 60)]
        #[OA\Property(description: 'Одно из значений sources в GET /site, кроме «Сайт»')]
        public string $source = 'Касса',
        #[Assert\Uuid]
        #[OA\Property(description: 'Резерв сотрудника, из которого берутся места. Без него места берутся из общего остатка')]
        public ?string $holdId = null,
    ) {
    }
}
