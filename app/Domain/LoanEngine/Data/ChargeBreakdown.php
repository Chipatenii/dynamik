<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Brick\Money\Money;

/**
 * The charges on an advance, SYSTEM_DESIGN.md section 5.2.
 */
final readonly class ChargeBreakdown
{
    public function __construct(
        // A, the amount applied for.
        public Money $amount,
        // f × A, deducted upfront.
        public Money $fee,
        // A − fee, what the borrower receives.
        public Money $disbursed,
        // r_d × A × d, worked out once over the whole term.
        public Money $interest,
        // A + interest, due on the repayment date.
        public Money $repayable,
        // d, days from disbursement to the repayment date.
        public int $days,
    ) {}
}
