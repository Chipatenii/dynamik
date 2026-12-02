<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * A payroll-deducted advance, repaid in monthly instalments (SYSTEM_DESIGN.md sections
 * 5.2, 5.4 and 5.5).
 */
final readonly class PayrollQuote
{
    /**
     * @param  list<Instalment>  $instalments
     */
    public function __construct(
        public Money $amount,
        public Money $applicationFee,
        public Money $youReceive,
        public Money $charges,
        public Money $totalRepayment,
        public CarbonImmutable $payoutDate,
        public int $tenureMonths,
        public CarbonImmutable $firstDeductionDate,
        public int $firstPeriodDays,
        public array $instalments,
    ) {}

    /**
     * The monthly repayment used for the 40% rule (section 5.7). The final instalment can
     * be a few ngwee more than the others after rounding (section 5.5), so the largest
     * instalment is used, which keeps every month within the limit.
     */
    public function monthlyRepayment(): Money
    {
        $largest = $this->instalments[0]->amount;

        foreach ($this->instalments as $instalment) {
            if ($instalment->amount->isGreaterThan($largest)) {
                $largest = $instalment->amount;
            }
        }

        return $largest;
    }
}
