<?php

namespace App\Domain;

use App\Entity\Client;
use App\Entity\Departure;
use App\Entity\Ticket;
use App\Entity\User;

/** Who performs the operation. An administrator who works in the staff portal has only the operations of an employee. */
final readonly class Actor
{
    private function __construct(
        public Portal $portal,
        public ?int $userId,
        public ?Client $client,
        public ?string $email,
        public ?Role $role,
        private ?User $user,
    ) {
    }

    public static function create(Portal $portal, User|Client|null $account = null, ?Role $role = null): self
    {
        $user = $account instanceof User ? $account : null;

        return new self($portal, $user?->id, $account instanceof Client ? $account : null, $account?->email, $role, $user);
    }

    public function isOwner(): bool
    {
        return Role::Owner === $this->role;
    }

    public function isAdmin(): bool
    {
        return Portal::Admin === $this->portal && true === $this->role?->isAdmin();
    }

    public function isEmployee(): bool
    {
        return null !== $this->role;
    }

    /** Email of an employee. Colleagues see only a part of it. */
    public function nameOf(User $employee): string
    {
        return $this->isAdmin() || $employee->id === $this->userId ? $employee->email : Ticket::mask($employee->email);
    }

    public function owns(Ticket $ticket): bool
    {
        // Not the objects: a transaction clears the entity manager and loads the client again.
        return null !== $this->client && $ticket->client?->id === $this->client->id;
    }

    /** @return list<string> */
    public function rights(): array
    {
        return $this->isOwner() ? Right::values() : ($this->user->rights ?? []);
    }

    public function can(Right $right): bool
    {
        return $this->isAdmin() && \in_array($right->value, $this->rights(), true);
    }

    public function canExport(): bool
    {
        return $this->isEmployee() && \in_array(Right::Reports->value, $this->rights(), true);
    }

    public function covers(Departure $departure): bool
    {
        return true === $this->role?->isAdmin() || ($this->isEmployee() && $this->user->covers($departure));
    }
}
