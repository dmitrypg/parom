<?php

namespace App\Domain;

enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Staff = 'staff';

    public function isAdmin(): bool
    {
        return self::Owner === $this || self::Admin === $this;
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Владелец',
            self::Admin => 'Администратор',
            self::Staff => 'Сотрудник',
        };
    }
}
