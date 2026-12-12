<?php

namespace App\Domain\Circulation;

use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;

final readonly class CheckinResult
{
    public function __construct(
        public Loan $loan,
        public int $daysOverdue,
        public ?Fine $fine,
        public ?Hold $nowReadyFor,
    ) {}
}
