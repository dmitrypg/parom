<?php

namespace App\Rest\Output;

use App\Entity\TransportType;
use OpenApi\Attributes as OA;

final readonly class TransportView
{
    public function __construct(
        public int $id,
        public string $name,
        #[OA\Property(description: 'Название на латинице', example: 'parom')]
        public string $slug,
        #[OA\Property(description: 'Адрес картинки иконки', example: '/transport_type/parom.svg')]
        public string $icon,
        #[OA\Property(description: 'true: вид виден на форме бронирования')]
        public bool $isVisible,
    ) {
    }

    public static function from(TransportType $t): self
    {
        return new self((int) $t->id, $t->name, $t->slug, $t->iconUrl(), $t->visible);
    }
}
