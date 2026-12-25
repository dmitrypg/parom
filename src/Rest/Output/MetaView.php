<?php

namespace App\Rest\Output;

final readonly class MetaView
{
    public function __construct(
        public string $title,
        public string $description,
    ) {
    }
}
