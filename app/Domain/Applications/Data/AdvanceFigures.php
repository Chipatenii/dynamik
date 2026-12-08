<?php

declare(strict_types=1);

namespace App\Domain\Applications\Data;

use App\Domain\LoanEngine\Data\Instalment;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * An advance's figures from LoanCalculator for one payout date: what the offer shows and,
 * once paid, what the borrower repays (SYSTEM_DESIGN.md sections 5 and 6.4).
 */
final readonly class AdvanceFigures
{
    /**
     * @param  list<Instalment>  $instalments  One for a non-payroll advance, one per payday otherwise.
     */
    public function __construct(
        public CarbonImmutable $payoutDate,
        public Money $applicationFee,
        public Money $youReceive,
        public Money $serviceFee,
        public Money $interest,
        public Money $totalRepayment,
        public Money $monthlyRepayment,
        public CarbonImmutable $firstRepaymentDate,
        public CarbonImmutable $finalRepaymentDate,
        public ?int $firstPeriodDays,
        public array $instalments,
    ) {}

    /**
     * Whether a later payout changed anything the borrower was shown.
     */
    public function sameAs(self $other): bool
    {
        return $this->totalRepayment->isEqualTo($other->totalRepayment)
            && $this->monthlyRepayment->isEqualTo($other->monthlyRepayment)
            && $this->youReceive->isEqualTo($other->youReceive)
            // Calendar dates, as a date read back from the database is midnight UTC, not Lusaka.
            && $this->firstRepaymentDate->toDateString() === $other->firstRepaymentDate->toDateString()
            && $this->finalRepaymentDate->toDateString() === $other->finalRepaymentDate->toDateString();
    }
}
