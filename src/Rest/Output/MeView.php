<?php

namespace App\Rest\Output;

use App\Domain\Portal;
use App\Domain\Right;
use App\Domain\Role;
use OpenApi\Attributes as OA;

final readonly class MeView
{
    /** @param list<Right> $rights */
    public function __construct(
        public string $email,
        public Portal $portal,
        #[OA\Property(description: 'null — пассажир')]
        public ?Role $role,
        public array $rights,
    ) {
    }
}
