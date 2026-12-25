<?php

namespace App\Rest\Validator;

use Symfony\Component\Validator\Constraint;

/** The value is the identifier of an existing row. Null is valid. */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class KnownRow extends Constraint
{
    /** @param class-string $entity */
    public function __construct(
        public string $entity,
        public string $message,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}
