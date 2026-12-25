<?php

namespace App\Rest\Output;

use App\Entity\ContentBlock;
use OpenApi\Attributes as OA;

final readonly class BlockView
{
    public function __construct(
        public ?string $title,
        #[OA\Property(description: 'Обычный текст без HTML')]
        public ?string $text,
    ) {
    }

    public static function from(ContentBlock $b): self
    {
        return new self($b->title ?: null, $b->text ?: null);
    }
}
