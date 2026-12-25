<?php

namespace App\Rest\Output;

use OpenApi\Attributes as OA;

final readonly class SiteView
{
    /**
     * @param list<string>            $steps
     * @param list<string>            $sources
     * @param list<Reference>         $directions
     * @param list<Reference>         $transports
     * @param list<BoardingPointView> $boardingPoints
     * @param list<DocumentView>      $documents
     */
    public function __construct(
        #[OA\Property(description: 'Тестовый режим, билеты не действуют')]
        public bool $demo,
        #[OA\Property(description: 'Письма отправляются. false: почта не подключена, письма копятся в очереди')]
        public bool $mailEnabled,
        public string $ticketTitle,
        #[OA\Property(description: 'Первый телефон из GET /content', deprecated: true)]
        public string $phone,
        #[OA\Property(description: 'Часы работы первого телефона', deprecated: true)]
        public string $hours,
        public int $maxGroup,
        #[OA\Property(description: 'Тексты шагов из GET /content', deprecated: true)]
        public array $steps,
        #[OA\Property(description: 'Точки оформления билетов')]
        public array $sources,
        public array $directions,
        public array $transports,
        public array $boardingPoints,
        public array $documents,
    ) {
    }
}
