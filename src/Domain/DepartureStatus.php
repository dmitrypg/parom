<?php

namespace App\Domain;

enum DepartureStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Open = 'open';
    case Moved = 'moved';
    case Boarding = 'boarding';
    case Departed = 'departed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function acceptsBooking(): bool
    {
        return \in_array($this, [self::Published, self::Open, self::Moved], true);
    }

    public function isPublic(): bool
    {
        return self::Draft !== $this && self::Cancelled !== $this;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Черновик',
            self::Published => 'Опубликован',
            self::Open => 'Бронирование открыто',
            self::Moved => 'Перенесён',
            self::Boarding => 'Посадка',
            self::Departed => 'Отправлен',
            self::Completed => 'Завершён',
            self::Cancelled => 'Отменён',
        };
    }

    public static function fromLabel(string $label): ?self
    {
        return array_find(self::cases(), static fn (self $case) => $case->label() === $label);
    }
}
