<?php

namespace App\Domain;

enum TicketStatus: string
{
    case Valid = 'valid';
    case PartlyUsed = 'partly_used';
    case Used = 'used';
    case Cancelled = 'cancelled';
    case Replaced = 'replaced';
    case NoShow = 'no_show';

    /** Tickets in these statuses occupy seats. */
    public const array LIVE = ['valid', 'partly_used', 'used'];

    public function isLive(): bool
    {
        return \in_array($this->value, self::LIVE, true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Действителен',
            self::PartlyUsed => 'Частично погашен',
            self::Used => 'Погашен',
            self::Cancelled => 'Отменён',
            self::Replaced => 'Заменён',
            self::NoShow => 'Неявка',
        };
    }
}
