<?php

namespace App\Domain;

enum NotificationKind: string
{
    case Ticket = 'ticket';
    case LoginCode = 'login_code';
    case Move = 'move';
    case Cancellation = 'cancellation';
    case VehicleUnavailable = 'vehicle_unavailable';
    case NoShow = 'no_show';
    case Request = 'hold_request';
    case Decision = 'hold_decision';
    case HoldExpired = 'hold_expired';
    case Offer = 'offer';
    case Copy = 'copy';
    case Reminder = 'reminder';

    public function label(): string
    {
        return match ($this) {
            self::Ticket => 'Билет',
            self::LoginCode => 'Код входа',
            self::Move => 'Перенос',
            self::Cancellation => 'Отмена',
            self::VehicleUnavailable => 'Транспорт недоступен',
            self::NoShow => 'Неявка',
            self::Request => 'Запрос',
            self::Decision => 'Решение',
            self::HoldExpired => 'Истечение резерва',
            self::Offer => 'Предложение',
            self::Copy => 'Копия',
            self::Reminder => 'Напоминание',
        };
    }

    public function carriesTicket(): bool
    {
        return \in_array($this, [self::Ticket, self::Copy, self::Move, self::Reminder], true);
    }
}
