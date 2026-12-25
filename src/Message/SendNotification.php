<?php

namespace App\Message;

final readonly class SendNotification
{
    public function __construct(public string $notificationId)
    {
    }
}
