<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Urgent message at the top of the site. */
#[ORM\Entity]
#[ORM\Table(name: 'announcement')]
class Announcement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 500)]
    public string $text = '';

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $endsAt = null;

    #[ORM\Column]
    public bool $enabled = true;

    public function isShown(\DateTimeImmutable $now): bool
    {
        return $this->enabled && (null === $this->startsAt || $this->startsAt <= $now) && (null === $this->endsAt || $this->endsAt > $now);
    }
}
