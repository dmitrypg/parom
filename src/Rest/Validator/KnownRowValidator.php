<?php

namespace App\Rest\Validator;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class KnownRowValidator extends ConstraintValidator
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof KnownRow) {
            throw new UnexpectedTypeException($constraint, KnownRow::class);
        }
        if (null !== $value && null === $this->em->find($constraint->entity, $value)) {
            $this->context->addViolation($constraint->message);
        }
    }
}
