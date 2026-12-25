<?php

namespace App\Entity;

use App\Domain\Network;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'boarding_point')]
#[ORM\UniqueConstraint(columns: ['direction_id', 'transport_id'])]
class BoardingPoint
{
    /** Order of the fields in the API. */
    public const array FIELDS = ['name', 'address', 'directions', 'parking', 'parkingHours', 'distance', 'entrance', 'photo', 'parkingPhoto'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Direction $direction;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public TransportType $transport;

    #[ORM\Column(length: 200)]
    public string $name = '';

    #[ORM\Column(length: 300)]
    public string $address = '';

    #[ORM\Column(length: 1000)]
    public string $directions = '';

    #[ORM\Column(length: 300)]
    public string $parking = '';

    #[ORM\Column(length: 300)]
    public string $parkingHours = '';

    #[ORM\Column(length: 100)]
    public string $distance = '';

    #[ORM\Column(length: 1000)]
    public string $entrance = '';

    #[ORM\Column(length: 1000)]
    public string $photo = '';

    #[ORM\Column(length: 1000)]
    public string $parkingPhoto = '';

    /** @param list<string> $values in the order of FIELDS */
    public function __construct(Direction $direction, TransportType $transport, array $values)
    {
        $this->direction = $direction;
        $this->transport = $transport;
        $this->fill($values);
    }

    /** Place of the point in lists of the interface. */
    public function index(): int
    {
        return $this->direction->index() * \count(Network::TRANSPORTS) + $this->transport->index();
    }

    /** @param list<string> $values */
    public function fill(array $values): void
    {
        foreach (self::FIELDS as $i => $field) {
            $this->$field = $values[$i];
        }
    }

    /** @return list<string> */
    public function toList(): array
    {
        return array_map(fn (string $field) => $this->$field, self::FIELDS);
    }
}
