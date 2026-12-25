<?php

namespace App\Rest\Input;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConsentInput
{
    public function __construct(
        public bool $terms,
        public bool $policy,
        #[Assert\Range(min: 1, max: 100000)]
        #[OA\Property(description: 'Версия принятых условий из GET /site')]
        public int $termsVersion,
        #[Assert\Range(min: 1, max: 100000)]
        public int $policyVersion,
    ) {
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return ['terms' => $this->terms, 'policy' => $this->policy, 'version' => $this->termsVersion.','.$this->policyVersion];
    }
}
