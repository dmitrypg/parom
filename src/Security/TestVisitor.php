<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/** In demo mode each browser of a passenger gets its own test address instead of a real email. */
final readonly class TestVisitor
{
    private const string ID = '_visit';

    public function __construct(
        #[Autowire('%env(bool:APP_DEMO)%')]
        private bool $demo,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    /** @return string|null null outside demo mode */
    public function email(Request $request): ?string
    {
        return $this->demo ? 'demo-'.substr(hash_hmac('sha256', $this->id($request), $this->secret), 0, 20).'@example.test' : null;
    }

    public function cookie(Request $request): Cookie
    {
        return Cookie::create($this->name($request), $this->id($request), time() + 86_400, secure: $request->isSecure());
    }

    private function id(Request $request): string
    {
        if (!$request->attributes->has(self::ID)) {
            $id = $request->cookies->getString($this->name($request));
            $request->attributes->set(self::ID, Uuid::isValid($id) ? $id : Uuid::v4()->toRfc4122());
        }

        return $request->attributes->get(self::ID);
    }

    private function name(Request $request): string
    {
        return $request->isSecure() ? '__Host-visit' : 'visit';
    }
}
