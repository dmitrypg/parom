<?php

namespace App\Domain;

use App\Entity\Departure;

/** Seats of one departure, all limits applied. */
final readonly class Availability
{
    public int $free;

    public function __construct(
        public Departure $departure,
        public int $capacity,
        public int $limit,
        public int $quota,
        public int $closeMinutes,
        public int $releaseMinutes,
        public int $used,
        public int $held,
        /** Seats taken on this date by all departures. */
        public int $dayLoad,
        /** Can be negative after a limit was lowered. */
        public int $left,
        public bool $closed,
    ) {
        $this->free = $closed ? 0 : max($left, 0);
    }

    /** @return array<string, mixed> */
    public function toPublicArray(): array
    {
        return [
            'time' => $this->departure->time,
            'key' => $this->departure->key(),
            'limit' => $this->limit,
            'closed' => $this->closed,
            'free' => $this->free,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $d = $this->departure;

        return $this->toPublicArray() + [
            'd' => $d->date,
            'r' => $d->direction->index(),
            'v' => $d->transport->index(),
            'id' => $d->id,
            'bus' => $d->vehicle->code,
            'name' => $d->vehicle->name,
            'paused' => $d->vehicle->paused,
            'cap' => $this->capacity,
            'quota' => $this->quota,
            'close' => $this->closeMinutes,
            'release' => $this->releaseMinutes,
            'status' => $d->status->label(),
            'day' => $this->dayLoad,
            'held' => $this->held,
            'used' => $this->used,
            'left' => $this->left,
        ];
    }
}
