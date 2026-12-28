<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Single row with id 1. The row is also the global lock of App\Service\Transaction. */
#[ORM\Entity]
#[ORM\Table(name: 'settings')]
class Settings
{
    public const int ID = 1;
    /** Source of the tickets that passengers book themselves. */
    public const string SITE = 'Сайт';

    #[ORM\Id]
    #[ORM\Column]
    public int $id = self::ID;

    /** Title of the browser tab. */
    #[ORM\Column(length: 200)]
    public string $siteTitle = 'Пролив · Керчь — Тамань';

    /** Description for search engines. */
    #[ORM\Column(length: 300)]
    public string $siteDescription = 'Бронирование мест на рейсы Керчь — Тамань';

    #[ORM\Column(length: 1000)]
    public string $mailIntro = '';

    #[ORM\Column(length: 1000)]
    public string $mailSignature = '';

    /** Seats per day on all departures. */
    #[ORM\Column]
    public int $dayLimit = 500;

    #[ORM\Column]
    public int $maxGroup = 8;

    /** Tickets of one email per travel date, and also per day of booking on the site. */
    #[ORM\Column]
    public int $ticketsPerEmail = 8;

    #[ORM\Column(options: ['default' => 2])]
    public int $ticketsPerDeparture = 2;

    /** Moves of tickets by the passenger, per email. */
    #[ORM\Column(options: ['default' => 5])]
    public int $movesPerDay = 5;

    /** Repeated letters with a ticket, per email. */
    #[ORM\Column(options: ['default' => 3])]
    public int $copiesPerDay = 3;

    /** Letters with a login code, per email. */
    #[ORM\Column(options: ['default' => 5])]
    public int $codesPerHour = 5;

    #[ORM\Column]
    public int $openDays = 90;

    #[ORM\Column]
    public int $closeMinutes = 15;

    #[ORM\Column]
    public int $staffQuota = 4;

    #[ORM\Column]
    public int $releaseMinutes = 30;

    #[ORM\Column(length: 100)]
    public string $ticketTitle = 'Пролив';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    public array $sources = [self::SITE, 'Касса'];

    /** @return list<string> sources that an employee can choose */
    public function officeSources(): array
    {
        return array_values(array_diff($this->sources, [self::SITE]));
    }
}
