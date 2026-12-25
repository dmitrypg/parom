<?php

namespace App\Service;

use App\Entity\Client;
use App\Entity\User;

final readonly class LoginResult
{
    public function __construct(
        /** Null while the second step is not done. */
        public User|Client|null $account,
        /** The emailed code, only in demo mode without mail delivery. */
        public ?string $code = null,
    ) {
    }
}
