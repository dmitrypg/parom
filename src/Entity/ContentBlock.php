<?php

namespace App\Entity;

use App\Domain\BlockPlace;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'content_block')]
class ContentBlock
{
    #[ORM\Column]
    public bool $enabled = true;

    public function __construct(
        /** EasyAdmin reads this identifier through getPlace(), which returns a string. */
        #[ORM\Id]
        #[ORM\Column(length: 20)]
        private BlockPlace $place,
        #[ORM\Column(length: 200)]
        public string $title = '',
        #[ORM\Column(length: 1000)]
        public string $text = '',
    ) {
    }

    public function getPlace(): string
    {
        return $this->place->value;
    }

    public function place(): BlockPlace
    {
        return $this->place;
    }

    /** @return list<self> texts of the prototype */
    public static function defaults(): array
    {
        return [
            new self(BlockPlace::Hero, 'Керчь — Тамань', 'Бронирование мест на рейсы'),
            new self(BlockPlace::BookingNote, '', 'Один билет действует в одну сторону. Места назначаются автоматически.'),
            new self(BlockPlace::Steps, 'Как организована поездка'),
            new self(BlockPlace::Boarding, 'Как добраться до точки посадки'),
        ];
    }
}
