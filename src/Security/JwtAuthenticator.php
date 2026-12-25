<?php

namespace App\Security;

use App\Domain\Portal;
use App\Entity\Client;
use App\Entity\User;
use App\Service\RoleResolver;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Tokens of the REST API. The API ignores cookies, so it needs no protection from cross-site requests.
 *
 * The type of the token is checked against the section. Without this check, a client
 * with the email of an employee could enter the staff API without a password.
 */
final class JwtAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly JWTEncoderInterface $jwt,
        private readonly RoleResolver $roles,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return str_starts_with($request->headers->get('Authorization', ''), 'Bearer ');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        try {
            $claims = $this->jwt->decode(substr($request->headers->get('Authorization', ''), 7));
        } catch (JWTDecodeFailureException) {
            $claims = [];
        }
        $type = Portal::tryFrom($claims['type'] ?? '');
        $account = match (true) {
            Portal::Staff === $type && !$this->isClientSection($request) => $this->em->find(User::class, (int) $claims['sub']),
            Portal::Passenger === $type && !$this->isStaffSection($request) => $this->em->find(Client::class, (int) $claims['sub']),
            default => null,
        };
        if (!$account || $account->tokenVersion !== ($claims['ver'] ?? null)
            || ($account instanceof User && null === $this->roles->roleOf($account, Portal::Staff))) {
            throw new CustomUserMessageAuthenticationException('Token is not valid.');
        }

        return new SelfValidatingPassport(new UserBadge($account->email, static fn () => $account));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    /** The visitor stays a guest, and the access rules decide whether the section is open for guests. */
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return null;
    }

    private function isStaffSection(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), '/api/v1/staff/');
    }

    /** The current session is common for clients and employees. */
    private function isClientSection(Request $request): bool
    {
        return !$this->isStaffSection($request) && '/api/v1/auth/session' !== $request->getPathInfo();
    }
}
