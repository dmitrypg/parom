<?php

namespace App\Rest\Output;

use App\Domain\TransportIcon;
use App\Entity\TransportType;

final readonly class TransportView
{
    public function __construct(
        public int $id,
        public string $name,
        public TransportIcon $icon,
    ) {
    }

    public static function from(TransportType $t): self
    {
        return new self($t->id, $t->name, $t->icon);
    }
}
