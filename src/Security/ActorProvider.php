<?php

namespace App\Security;

use App\Domain\Actor;
use App\Domain\Portal;
use App\Entity\Client;
use App\Entity\User;
use App\Service\RoleResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class ActorProvider
{
    public function __construct(
        private RequestStack $requests,
        private RoleResolver $roles,
    ) {
    }

    /** In the REST API employees and administrators have the rights of the staff portal. */
    public function create(?UserInterface $account): Actor
    {
        if ($account instanceof User) {
            $path = Portal::fromPath($this->requests->getCurrentRequest()?->getPathInfo() ?? '');
            $portal = Portal::Admin === $path ? $path : Portal::Staff;

            return Actor::create($portal, $account, $this->roles->roleOf($account, $portal));
        }

        return Actor::create(Portal::Passenger, $account instanceof Client ? $account : null);
    }
}
