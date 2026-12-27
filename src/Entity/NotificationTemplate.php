<?php

namespace App\Entity;

use App\Domain\NotificationKind;
use Doctrine\ORM\Mapping as ORM;

/** Subject of the emails of one kind. */
#[ORM\Entity]
#[ORM\Table(name: 'notification_template')]
class NotificationTemplate
{
    /** EasyAdmin reads this identifier through getKind(), which returns a string. */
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

    public function getKind(): string
    {
        return $this->kind->value;
    }
}
