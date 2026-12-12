<?php

namespace App\Enums;

enum CopyStatus: string
{
    case Available = 'available';
    case OnLoan = 'on_loan';
    case OnHoldShelf = 'on_hold_shelf';
    case InRepair = 'in_repair';
    case Lost = 'lost';
    case Withdrawn = 'withdrawn';

    /**
     * Statuses a librarian may set by hand. The others follow from loans and holds.
     *
     * @return list<self>
     */
    public static function manual(): array
    {
        return [self::Available, self::InRepair, self::Lost, self::Withdrawn];
    }

    public function isInCirculation(): bool
    {
        return $this === self::OnLoan || $this === self::OnHoldShelf;
    }

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::OnLoan => 'On loan',
            self::OnHoldShelf => 'On hold shelf',
            self::InRepair => 'In repair',
            self::Lost => 'Lost',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
