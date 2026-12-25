<?php

namespace App\Entity;

use App\Domain\ContactType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'contact')]
class Contact
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 20)]
    public ContactType $type = ContactType::Phone;

    #[ORM\Column(length: 100)]
    public string $title = '';

    #[ORM\Column(length: 200)]
    public string $value = '';

    #[ORM\Column(length: 200)]
    public string $hours = '';

    /** @var list<string> values of App\Domain\ContactPlace */
    #[ORM\Column(type: Types::JSON)]
    public array $places = ['header', 'footer'];

    #[ORM\Column]
    public int $position = 0;

    #[ORM\Column]
    public bool $enabled = true;
}
