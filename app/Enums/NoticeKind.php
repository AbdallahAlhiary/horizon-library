<?php

namespace App\Enums;

enum NoticeKind: string
{
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case HoldReady = 'hold_ready';
    case HoldExpired = 'hold_expired';
    case FineAssessed = 'fine_assessed';
}
