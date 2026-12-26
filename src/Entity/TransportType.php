<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Reference table, the initial rows are in App\Domain\Network. The identifiers start from 1. */
#[ORM\Entity]
#[ORM\Table(name: 'transport_type')]
#[ORM\UniqueConstraint(name: 'uniq_transport_type_slug', columns: ['slug'])]
#[UniqueEntity(fields: ['slug'], message: 'Такой slug уже есть.')]
class TransportType
{
    public const string ICON_DIR = '/transport_type/';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::SMALLINT)]
    public ?int $id = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(length: 100)]
    public string $name = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Укажите название на латинице: строчные буквы, цифры и дефис.')]
    #[ORM\Column(length: 100)]
    public string $slug = '';

    /** File name in public/transport_type. */
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[ORM\Column(length: 255)]
    public string $icon = '';

    /** Seats per day on all departures of the type. */
    #[ORM\Column]
    public int $dayLimit = 500;

    /** False hides the type from the booking form. Tickets and staff still see it. */
    #[ORM\Column]
    public bool $visible = true;

    public function __construct(?int $id = null, string $name = '', string $slug = '', string $icon = '')
    {
        $this->id = $id;
        $this->name = $name;
        $this->slug = $slug;
        $this->icon = $icon;
    }

    public function iconUrl(): string
    {
        return str_starts_with($this->icon, '/') ? $this->icon : self::ICON_DIR.$this->icon;
    }

    /** Number of the row in the old interface. */
    public function index(): int
    {
        return $this->id - 1;
    }

    public static function idOf(int $index): int
    {
        return $index + 1;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
