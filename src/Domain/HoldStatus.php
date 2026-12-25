<?php

namespace App\Domain;

enum HoldStatus: string
{
    case Active = 'active';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Released = 'released';
    case Spent = 'spent';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function isOpen(): bool
    {
        return self::Active === $this || self::Pending === $this;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активен',
            self::Pending => 'На согласовании',
            self::Rejected => 'Отклонён',
            self::Released => 'Освобождён',
            self::Spent => 'Использован',
            self::Expired => 'Истёк',
            self::Cancelled => 'Отменён',
        };
    }
}
