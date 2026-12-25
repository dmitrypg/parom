<?php

namespace App\Security;

use App\Domain\Portal;
use App\Entity\UserSession;
use App\Service\Authentication;
use App\Service\RoleResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/** Sessions of the pages. Each portal has its own cookie. The sessions are in the database, so an administrator can revoke them. */
final class SessionAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RoleResolver $roles,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->cookies->has(Portal::fromPath($request->getPathInfo())->cookie());
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $portal = Portal::fromPath($request->getPathInfo());
        $session = $this->em->find(UserSession::class, Authentication::hashToken($request->cookies->getString($portal->cookie())));
        $account = $session?->client ?? $session?->user;
        if (!$account || $session->portal !== $portal || $session->expiresAt <= new \DateTimeImmutable()
            || ($session->user && null === $this->roles->roleOf($session->user, $portal))) {
            throw new CustomUserMessageAuthenticationException('Session is not valid.');
        }

        return new SelfValidatingPassport(new UserBadge($account->email, static fn () => $account));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    /** An expired session makes the visitor a guest, it is not an error. */
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null;
    }
}
