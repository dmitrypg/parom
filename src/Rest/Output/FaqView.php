<?php

namespace App\Rest\Output;

use App\Entity\FaqItem;

final readonly class FaqView
{
    public function __construct(
        public int $id,
        public string $question,
        public string $answer,
    ) {
    }

    public static function from(FaqItem $f): self
    {
        return new self($f->id, $f->question, $f->answer);
    }
}
