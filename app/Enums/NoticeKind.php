<?php

namespace App\Enums;

enum NoticeKind: string
{
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case HoldReady = 'hold_ready';
    case HoldExpired = 'hold_expired';
    case HoldCancelled = 'hold_cancelled';
    case FineAssessed = 'fine_assessed';
}
