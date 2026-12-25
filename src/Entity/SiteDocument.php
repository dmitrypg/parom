<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'site_document')]
class SiteDocument
{
    #[ORM\Id]
    #[ORM\Column]
    public int $position;

    #[ORM\Column(length: 200)]
    public string $name;

    #[ORM\Column(length: 200)]
    public string $url;

    #[ORM\Column]
    public int $version = 1;

    /** @var resource|string|null uploaded PDF, null for the file shipped with the project */
    #[ORM\Column(type: Types::BLOB, length: 16777215, nullable: true)]
    public $content;

    public function __construct(int $position, string $name, string $url)
    {
        $this->position = $position;
        $this->name = $name;
        $this->url = $url;
    }
}
