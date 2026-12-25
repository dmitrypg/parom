<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'audit_log')]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    public function __construct(
        /** Email at the moment of the event, guests are recorded too. */
        #[ORM\Column(length: 180)]
        public string $actor,
        #[ORM\Column(length: 30)]
        public string $action,
        #[ORM\Column(length: 200)]
        public string $object,
        #[ORM\Column(length: 500)]
        public string $details,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}
