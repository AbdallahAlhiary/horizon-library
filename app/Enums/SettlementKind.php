<?php

namespace App\Enums;

enum SettlementKind: string
{
    case Payment = 'payment';
    case Waiver = 'waiver';
}
