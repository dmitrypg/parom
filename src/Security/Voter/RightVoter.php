<?php

namespace App\Security\Voter;

use App\Domain\Right;
use App\Security\ActorProvider;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Attribute "RIGHT_" with a value of App\Domain\Right, for example RIGHT_reports. @extends Voter<string, mixed> */
final class RightVoter extends Voter
{
    public const string REPORTS = 'RIGHT_reports';
    private const string PREFIX = 'RIGHT_';

    public function __construct(private readonly ActorProvider $actors)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return str_starts_with($attribute, self::PREFIX);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $actor = $this->actors->create($token->getUser());
        $right = Right::from(substr($attribute, \strlen(self::PREFIX)));

        return Right::Reports === $right ? $actor->canExport() : $actor->can($right);
    }
}
