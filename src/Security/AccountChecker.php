<?php

namespace App\Security;

use App\Entity\Client;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Runs on each request, so a block works at once. */
final class AccountChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (($user instanceof User || $user instanceof Client) && $user->blocked) {
            throw new CustomUserMessageAccountStatusException('Доступ заблокирован');
        }
        if ($user instanceof User && $user->deleted) {
            throw new CustomUserMessageAccountStatusException('Доступ закрыт');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
