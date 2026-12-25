<?php

namespace App\Rest\Output;

use App\Entity\BoardingPoint;

/** Place of arrival. */
final readonly class PlaceView
{
    public function __construct(
        public string $name,
        public string $address,
    ) {
    }

    public static function from(BoardingPoint $p): self
    {
        return new self($p->name, $p->address);
    }
}
