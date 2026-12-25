<?php

namespace App\Security\Voter;

use App\Entity\Departure;
use App\Security\ActorProvider;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** The departure is in the assignment of the employee. @extends Voter<string, Departure> */
final class DepartureVoter extends Voter
{
    public const string SERVE = 'DEPARTURE_SERVE';

    public function __construct(private readonly ActorProvider $actors)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::SERVE === $attribute && $subject instanceof Departure;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->actors->create($token->getUser())->covers($subject);
    }
}
