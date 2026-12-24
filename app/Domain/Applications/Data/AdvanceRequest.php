<?php

declare(strict_types=1);

namespace App\Domain\Applications\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * What the borrower asks for (PHASES.md P2-02, P2-04 and P2-06): whole months for a payroll
 * employer, a repayment date otherwise. The employer and repayment method are never taken
 * from the form.
 */
final readonly class AdvanceRequest
{
    public function __construct(
        public Money $amount,
        public Money $netPay,
        public Money $otherLoanRepayments,
        public ?int $tenureMonths,
        public ?CarbonImmutable $repaymentDate,
    ) {}
}
