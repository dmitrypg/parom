<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'consent')]
#[ORM\Index(columns: ['email'])]
class Consent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(length: 180)]
        public string $email,
        #[ORM\Column]
        public int $termsVersion,
        #[ORM\Column]
        public int $policyVersion,
        /** Employee who confirmed the consent of the passenger at the ticket office. */
        #[ORM\ManyToOne]
        public ?User $employee = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}
