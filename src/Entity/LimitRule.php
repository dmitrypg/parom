<?php

namespace App\Entity;

use App\Doctrine\LocalDateType;
use Doctrine\ORM\Mapping as ORM;

/** Extra daily limit for a period. Null direction or transport means all. */
#[ORM\Entity]
#[ORM\Table(name: 'limit_rule')]
class LimitRule
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $id;

    #[ORM\Column(type: LocalDateType::NAME)]
    public string $dateFrom;

    #[ORM\Column(type: LocalDateType::NAME)]
    public string $dateTo;

    #[ORM\ManyToOne]
    public ?Direction $direction = null;

    #[ORM\ManyToOne]
    public ?TransportType $transport = null;

    #[ORM\Column]
    public int $seatLimit;

    public function appliesTo(Departure $departure): bool
    {
        return $this->dateFrom <= $departure->date && $this->dateTo >= $departure->date
            && (null === $this->direction || $this->direction === $departure->direction)
            && (null === $this->transport || $this->transport === $departure->transport);
    }
}
