<?php

namespace App\Rest\Output;

use App\Domain\ContactPlace;
use App\Domain\ContactType;
use App\Entity\Contact;
use OpenApi\Attributes as OA;

final readonly class ContactView
{
    /** @param list<ContactPlace> $places */
    public function __construct(
        public int $id,
        public ContactType $type,
        #[OA\Property(example: 'Касса в Керчи')]
        public string $title,
        public string $value,
        #[OA\Property(description: 'Готовая ссылка. null: показываем текст', example: 'tel:+70000000000')]
        public ?string $url,
        public ?string $hours,
        #[OA\Property(description: 'Где показывать')]
        public array $places,
    ) {
    }

    public static function from(Contact $c): self
    {
        return new self($c->id, $c->type, $c->title, $c->value, $c->type->url($c->value), $c->hours ?: null, array_map(ContactPlace::from(...), $c->places));
    }
}
