<?php

namespace App\Rest\Output;

use App\Entity\Vehicle;

final readonly class VehicleInfo
{
    public function __construct(
        public string $code,
        public string $name,
        public bool $paused,
    ) {
    }

    public static function from(Vehicle $v): self
    {
        return new self($v->code, $v->name, $v->paused);
    }
}
