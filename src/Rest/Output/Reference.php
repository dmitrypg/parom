<?php

namespace App\Rest\Output;

use App\Entity\Direction;
use App\Entity\TransportType;

final readonly class Reference
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
    }

    public static function from(Direction|TransportType $row): self
    {
        return new self($row->id, $row->name);
    }
}
