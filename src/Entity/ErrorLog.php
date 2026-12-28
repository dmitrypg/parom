<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Error of the application. App\Logger\DatabaseHandler writes the rows, the panel only reads them. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'error_log')]
#[ORM\Index(columns: ['created_at'])]
class ErrorLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 20)]
    public string $level;

    /** Class of the exception, empty for a message without one. */
    #[ORM\Column(length: 255)]
    public string $type;

    #[ORM\Column(type: 'text')]
    public string $message;

    /** File and line. */
    #[ORM\Column(length: 500)]
    public string $place;

    /** Method and path of the request, or the console command. */
    #[ORM\Column(length: 500)]
    public string $source;

    /** Role and number of the account, without the email. */
    #[ORM\Column(length: 50)]
    public string $account;

    #[ORM\Column(type: 'text')]
    public string $trace;
}
