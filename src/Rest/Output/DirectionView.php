<?php

namespace App\Rest\Output;

use App\Entity\BoardingPoint;
use App\Entity\Direction;
use OpenApi\Attributes as OA;

final readonly class DirectionView
{
    /** @param list<DirectionTransportView> $transports */
    public function __construct(
        public int $id,
        public string $name,
        #[OA\Property(description: 'Откуда', example: 'Керчь')]
        public string $from,
        #[OA\Property(description: 'Куда', example: 'Тамань')]
        public string $to,
        #[OA\Property(description: 'Виды транспорта с точкой посадки в этом направлении')]
        public array $transports,
    ) {
    }

    /** @param list<BoardingPoint> $points points of all directions */
    public static function from(Direction $d, array $points): self
    {
        $transports = [];
        foreach ($points as $point) {
            if ($point->direction === $d && $point->transport->visible) {
                $transports[] = DirectionTransportView::from($point, array_find(
                    $points,
                    static fn (BoardingPoint $p) => $p->transport === $point->transport && $p->direction->from === $d->to && $p->direction->to === $d->from,
                ));
            }
        }

        return new self($d->id, $d->name, $d->from, $d->to, $transports);
    }
}
