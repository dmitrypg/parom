<?php

namespace App\Rest\Output;

use App\Entity\Announcement;
use OpenApi\Attributes as OA;

final readonly class AnnouncementView
{
    public function __construct(
        public int $id,
        public string $text,
        #[OA\Property(description: 'После этого времени сайт скрывает объявление сам. null: без срока')]
        public ?\DateTimeImmutable $endsAt,
    ) {
    }

    public static function from(Announcement $a): self
    {
        return new self($a->id, $a->text, $a->endsAt);
    }
}
