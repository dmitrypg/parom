<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Makes repeated requests harmless. */
#[ORM\Entity]
#[ORM\Table(name: 'processed_operation')]
#[ORM\Index(columns: ['created_at'])]
class ProcessedOperation
{
    /** SHA-256 of actor, action and request id. */
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    public string $hash;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;
}
