<?php

namespace App\Service;

use App\Domain\DepartureKey;
use App\Entity\Departure;
use App\Entity\Direction;
use App\Entity\TransportType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DepartureFinder
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function find(DepartureKey $key): ?Departure
    {
        return $this->em->getRepository(Departure::class)->findOneBy([
            'date' => $key->date,
            'direction' => Direction::idOf($key->direction),
            'transport' => TransportType::idOf($key->transport),
            'time' => $key->time,
        ]);
    }
}
