<?php

namespace App\Entity;

use App\Domain\Role;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Employee, administrator or owner. Passengers are in App\Entity\Client. */
#[ORM\Entity]
// The backticks: "user" is a reserved word in PostgreSQL.
#[ORM\Table(name: '`user`')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    public string $email;

    /** Null closes the access. The row stays, because tickets and events refer to it. */
    #[ORM\Column(length: 20, nullable: true)]
    public ?Role $role = null;

    #[ORM\Column]
    public bool $blocked = false;

    /** Null until an administrator sets the first password. */
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $passwordHash = null;

    #[ORM\Column]
    public int $failedLogins = 0;

    /** Stops new logins only, the open sessions continue. */
    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $lockedUntil = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $lastLoginAt = null;

    /** A JWT with another version is not accepted. */
    #[ORM\Column]
    public int $tokenVersion = 1;

    /** @var list<string> values of App\Domain\Right */
    #[ORM\Column(type: Types::JSON)]
    public array $rights = [];

    /** The four assignment fields limit the work of an employee. Null means no limit. */
    #[ORM\ManyToOne]
    public ?Direction $direction = null;

    #[ORM\ManyToOne]
    public ?TransportType $transport = null;

    #[ORM\ManyToOne]
    public ?BoardingPoint $point = null;

    #[ORM\ManyToOne]
    public ?Departure $departure = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(string $email)
    {
        $this->email = $email;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function covers(Departure $departure): bool
    {
        return !$this->blocked
            && (null === $this->direction || $this->direction->id === $departure->direction->id)
            && (null === $this->transport || $this->transport->id === $departure->transport->id)
            && (null === $this->point || ($this->point->direction->id === $departure->direction->id && $this->point->transport->id === $departure->transport->id))
            && (null === $this->departure || $this->departure->id === $departure->id);
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return match ($this->role) {
            Role::Owner => ['ROLE_OWNER'],
            Role::Admin => ['ROLE_ADMIN'],
            Role::Staff => ['ROLE_STAFF'],
            null => [],
        };
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }
}
