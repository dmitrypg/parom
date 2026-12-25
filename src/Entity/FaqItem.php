<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'faq_item')]
class FaqItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 300)]
    public string $question = '';

    #[ORM\Column(length: 2000)]
    public string $answer = '';

    #[ORM\Column]
    public int $position = 0;

    #[ORM\Column]
    public bool $enabled = true;
}
