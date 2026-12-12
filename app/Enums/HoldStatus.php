<?php

namespace App\Enums;

enum HoldStatus: string
{
    case Waiting = 'waiting';
    case Ready = 'ready';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function isOpen(): bool
    {
        return $this === self::Waiting || $this === self::Ready;
    }
}
