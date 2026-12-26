<?php

namespace App\Rest\Output;

use App\Entity\BoardingPoint;
use OpenApi\Attributes as OA;

final readonly class DirectionTransportView
{
    public function __construct(
        public int $id,
        public string $name,
        #[OA\Property(description: 'Название на латинице', example: 'parom')]
        public string $slug,
        #[OA\Property(description: 'Адрес картинки иконки', example: '/transport_type/parom.svg')]
        public string $icon,
        #[OA\Property(description: 'Где садиться')]
        public BoardingPlaceView $boardingPoint,
        #[OA\Property(description: 'Куда прибывает. null: не указано')]
        public ?PlaceView $arrival,
    ) {
    }

    /** @param BoardingPoint|null $arrival point of the same transport in the opposite direction */
    public static function from(BoardingPoint $point, ?BoardingPoint $arrival): self
    {
        $t = $point->transport;

        return new self($t->id, $t->name, $t->slug, $t->iconUrl(), BoardingPlaceView::from($point), $arrival ? PlaceView::from($arrival) : null);
    }
}
