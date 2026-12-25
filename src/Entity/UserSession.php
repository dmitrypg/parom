<?php

namespace App\Entity;

use App\Domain\Portal;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_session')]
#[ORM\Index(columns: ['expires_at'])]
class UserSession
{
    /** SHA-256 of the cookie value. */
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    public string $tokenHash;

    /** Employee. One of the two accounts is always set. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?User $user = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Client $client = null;

    #[ORM\Column(length: 20)]
    public Portal $portal;

    #[ORM\Column]
    public \DateTimeImmutable $expiresAt;
}
