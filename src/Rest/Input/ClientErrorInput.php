<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ClientErrorInput
{
    public function __construct(
        #[Assert\Choice(choices: ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])]
        #[OA\Property(description: 'Метод запроса, который не удался')]
        public string $method,
        #[Assert\Length(max: 200), Assert\Regex('~^/[\w/.%-]*$~')]
        #[OA\Property(description: 'Путь этого запроса без параметров', example: '/api/v1/departures')]
        public string $path,
        #[Assert\Range(min: 0, max: 599)]
        #[OA\Property(description: 'Код ответа, если ответ пришёл, но прочитать его нельзя. 0: ответа не было')]
        public int $status = 0,
        #[Assert\Range(min: 0, max: 604800)]
        #[OA\Property(description: 'Сколько секунд назад это случилось')]
        public int $secondsAgo = 0,
        #[OA\Property(description: 'Видел ли браузер сеть в этот момент')]
        public bool $online = true,
        #[OA\Property(description: 'Помог ли автоматический повтор')]
        public bool $recovered = false,
    ) {
    }
}
