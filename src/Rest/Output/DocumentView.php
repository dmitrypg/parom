<?php

namespace App\Rest\Output;

use App\Entity\SiteDocument;
use OpenApi\Attributes as OA;

final readonly class DocumentView
{
    public function __construct(
        #[OA\Property(description: '0 — условия использования, 1 — политика обработки персональных данных')]
        public int $position,
        public string $name,
        public string $url,
        public int $version,
    ) {
    }

    public static function from(SiteDocument $d): self
    {
        return new self($d->position, $d->name, $d->url, $d->version);
    }
}
