<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/** Passenger with a confirmed email. There is no password, the passenger signs in with an emailed code. */
#[ORM\Entity]
#[ORM\Table(name: 'client')]
class Client implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    public string $email;

    #[ORM\Column]
    public bool $blocked = false;

    /** A JWT with another version is not accepted. */
    #[ORM\Column]
    public int $tokenVersion = 1;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $lastLoginAt = null;

    /** First login, which confirms the email. */
    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(string $email)
    {
        $this->email = $email;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_CLIENT'];
    }
}
