<?php

namespace App\Entity;

use App\Doctrine\LocalDateType;
use Doctrine\ORM\Mapping as ORM;

/** Lock row: every operation that changes seats of a date locks the row of this date first. */
#[ORM\Entity]
#[ORM\Table(name: 'service_day')]
class ServiceDay
{
    #[ORM\Id]
    #[ORM\Column(name: 'service_date', type: LocalDateType::NAME)]
    public string $date;
}
