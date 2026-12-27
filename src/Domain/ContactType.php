<?php

namespace App\Domain;

enum ContactType: string
{
    case Phone = 'phone';
    case Email = 'email';
    case Telegram = 'telegram';
    case Max = 'max';
    case Address = 'address';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Телефон',
            self::Email => 'Почта',
            self::Telegram => 'Telegram',
            self::Max => 'MAX',
            self::Address => 'Адрес',
        };
    }

    /** @return string|null address for the link, null when the value is only text */
    public function url(string $value): ?string
    {
        return match ($this) {
            self::Phone => 'tel:'.preg_replace('/[^\d+]/', '', $value),
            self::Email => 'mailto:'.$value,
            self::Telegram => str_starts_with($value, 'https://') ? $value : 'https://t.me/'.ltrim($value, '@'),
            self::Max => str_starts_with($value, 'https://') ? $value : null,
            self::Address => null,
        };
    }
}
