<?php

namespace App\Service;

use App\Domain\Portal;
use App\Domain\Role;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The demo account is the owner in one portal and an employee in the other. */
final readonly class RoleResolver
{
    public const string DEMO_EMAIL = 'admin@admin.ru';

    public function __construct(
        #[Autowire('%env(bool:APP_DEMO)%')]
        private bool $demo,
    ) {
    }

    public function isDemoAccount(string $email): bool
    {
        return $this->demo && self::DEMO_EMAIL === $email;
    }

    /** @return Role|null null when the user cannot work in the portal */
    public function roleOf(User $user, Portal $portal): ?Role
    {
        if ($user->deleted || Portal::Passenger === $portal || (self::DEMO_EMAIL === $user->email && !$this->demo)) {
            return null;
        }
        if ($this->isDemoAccount($user->email)) {
            return Portal::Admin === $portal ? Role::Owner : Role::Staff;
        }

        return $portal->accepts($user->role) ? $user->role : null;
    }
}
