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
        #[ORM\Id]
        #[ORM\Column(length: 20)]
        public BlockPlace $place,
        #[ORM\Column(length: 200)]
        public string $title = '',
        #[ORM\Column(length: 1000)]
        public string $text = '',
    ) {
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
