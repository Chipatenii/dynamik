<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * A direct-settlement advance, repaid in one amount (SYSTEM_DESIGN.md sections 5.2
 * and 5.3).
 */
final readonly class NonPayrollQuote
{
    public function __construct(
        public Money $amount,
        public Money $applicationFee,
        public Money $youReceive,
        public Money $charges,
        public Money $totalRepayment,
        public CarbonImmutable $payoutDate,
        public CarbonImmutable $repaymentDate,
        public int $days,
    ) {}

    /**
     * Section 5.7: the single repayment counts as the monthly repayment.
     */
    public function monthlyRepayment(): Money
    {
        return $this->totalRepayment;
    }
}
