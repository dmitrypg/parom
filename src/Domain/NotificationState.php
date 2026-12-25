<?php

namespace App\Domain;

enum NotificationState: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ожидает',
            self::Sent => 'Принято API',
            self::Failed => 'Ошибка',
            self::Skipped => 'Неактуально',
        };
    }
}
