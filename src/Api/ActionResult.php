<?php

namespace App\Api;

use App\Entity\Client;
use App\Entity\Ticket;
use App\Entity\User;

final readonly class ActionResult
{
    /**
     * @param array<string, mixed> $data body of the response
     */
    public function __construct(
        public array $data = [],
        /** Saved entity for the REST API. Null when a repeated request changed nothing. */
        public mixed $entity = null,
        /** Account that has just signed in. */
        public User|Client|null $account = null,
    ) {
    }

    public static function ticket(Ticket $ticket): self
    {
        return new self(['item' => $ticket->toArray()], entity: $ticket);
    }
}
