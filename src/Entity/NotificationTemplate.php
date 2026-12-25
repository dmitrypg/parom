<?php

namespace App\Entity;

use App\Domain\NotificationKind;
use Doctrine\ORM\Mapping as ORM;

/** Subject of the emails of one kind. */
#[ORM\Entity]
#[ORM\Table(name: 'notification_template')]
class NotificationTemplate
{
    #[ORM\Id]
    #[ORM\Column(length: 40)]
    public NotificationKind $kind;

    #[ORM\Column(length: 200)]
    public string $subject;

    public function __construct(NotificationKind $kind)
    {
        $this->kind = $kind;
        $this->subject = $kind->label().' · Пролив';
    }
}
