<?php

namespace App\Domain;

enum Portal: string
{
    case Passenger = 'passenger';
    case Staff = 'staff';
    case Admin = 'admin';

    public const string ADMIN_API = '/api/v1/admin';

    public function cookie(): string
    {
        return 'proliv_'.$this->value;
    }

    public function path(): string
    {
        return self::Passenger === $this ? '/' : '/'.$this->value;
    }

    public static function fromPath(string $path): self
    {
        return preg_match('#^/(?:api/v1/(?=admin/))?(staff|admin)(/|$)#', $path, $m) ? self::from($m[1]) : self::Passenger;
    }

    public function accepts(?Role $role): bool
    {
        return match ($this) {
            self::Passenger => true,
            self::Staff => null !== $role,
            self::Admin => true === $role?->isAdmin(),
        };
    }
}
