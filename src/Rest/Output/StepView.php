<?php

namespace App\Rest\Output;

use App\Domain\StepIcon;
use App\Entity\TripStep;

final readonly class StepView
{
    public function __construct(
        public int $id,
        public string $text,
        public StepIcon $icon,
    ) {
    }

    public static function from(TripStep $s): self
    {
        return new self($s->id, $s->text, $s->icon);
    }
}
