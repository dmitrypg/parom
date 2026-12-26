<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'boarding_point')]
#[ORM\UniqueConstraint(columns: ['direction_id', 'transport_id'])]
#[UniqueEntity(fields: ['direction', 'transport'], message: 'Такая точка посадки уже есть.')]
class BoardingPoint
{
    /** Order of the fields in the API. */
    public const array FIELDS = ['name', 'address', 'directions', 'parking', 'parkingHours', 'distance', 'entrance', 'photo', 'parkingPhoto'];

    /** Empty, an https URL, or a path from the site root. */
    private const string PHOTO_URL = '#^(?:|https://.+|/(?!/).+)$#';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[Assert\NotNull]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Direction $direction;

    #[Assert\NotNull]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public TransportType $transport;

    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    #[ORM\Column(length: 200)]
    public string $name = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 300)]
    #[ORM\Column(length: 300)]
    public string $address = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 1000)]
    #[ORM\Column(length: 1000)]
    public string $directions = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 300)]
    #[ORM\Column(length: 300)]
    public string $parking = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 300)]
    #[ORM\Column(length: 300)]
    public string $parkingHours = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(length: 100)]
    public string $distance = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 1000)]
    #[ORM\Column(length: 1000)]
    public string $entrance = '';

    #[Assert\Length(max: 1000)]
    #[Assert\Regex(pattern: self::PHOTO_URL, message: 'Ссылка на фото должна начинаться с https:// или с /.')]
    #[ORM\Column(length: 1000)]
    public string $photo = '';

    #[Assert\Length(max: 1000)]
    #[Assert\Regex(pattern: self::PHOTO_URL, message: 'Ссылка на фото должна начинаться с https:// или с /.')]
    #[ORM\Column(length: 1000)]
    public string $parkingPhoto = '';

    /** @param list<string> $values in the order of FIELDS */
    public function __construct(?Direction $direction = null, ?TransportType $transport = null, array $values = [])
    {
        if (null !== $direction) {
            $this->direction = $direction;
        }
        if (null !== $transport) {
            $this->transport = $transport;
        }
        if ([] !== $values) {
            $this->fill($values);
        }
    }

    /** Place of the point in lists of the interface. */
    public function index(int $transports): int
    {
        return $this->direction->index() * $transports + $this->transport->index();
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
