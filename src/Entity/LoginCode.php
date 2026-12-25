<?php

namespace App\Entity;

use App\Domain\Portal;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'login_code')]
class LoginCode
{
    #[ORM\Id]
    #[ORM\Column(length: 180)]
    public string $email;

    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public Portal $portal;

    #[ORM\Column(length: 64)]
    public string $codeHash;

    /** Wrong answers. The code stops working after several of them. */
    #[ORM\Column]
    public int $attempts = 0;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;
}
