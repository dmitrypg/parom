<?php

namespace App\Domain;

use App\Exception\ApiException;

/** Public departure identifier: "2026-12-25|0|1|09:00" (date, direction, transport, Moscow time). The numbers are indexes of the old interface. */
final readonly class DepartureKey implements \Stringable
{
    public function __construct(
        public string $date,
        public int $direction,
        public int $transport,
        public string $time,
    ) {
    }

    public static function parse(string $key): self
    {
        ApiException::unless(
            1 === preg_match('/^(\d{4}-\d\d-\d\d)\|(\d{1,3})\|(\d{1,3})\|((?:[01]\d|2[0-3]):[0-5]\d)$/D', $key, $m) && Moscow::isDate($m[1]),
            'Проверьте рейс',
        );

        return new self($m[1], (int) $m[2], (int) $m[3], $m[4]);
    }

    public function departsAt(): \DateTimeImmutable
    {
        return Moscow::instant($this->date, $this->time);
    }

    public function __toString(): string
    {
        return "$this->date|$this->direction|$this->transport|$this->time";
    }
}
