<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class TransportQuery
{
    public function __construct(
        #[Assert\Choice(choices: ['true', 'false'], message: 'Укажите true или false.')]
        #[OA\Property(description: 'true: только видимые, false: только скрытые. Без параметра приходят все', enum: ['true', 'false'])]
        public ?string $isVisible = null,
    ) {
    }

    public function visible(): ?bool
    {
        return null === $this->isVisible ? null : 'true' === $this->isVisible;
    }
}
