<?php

declare(strict_types=1);

namespace App\Domain\PublicSite\Actions;

use App\Domain\LoanEngine\Data\ChargeBreakdown;
use App\Domain\LoanEngine\DefaultPricing;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The public loan estimator (PHASES.md P1-04). Display only: it reads no stored
 * data and stores nothing.
 */
final class EstimateCharges
{
    public function __construct(
        private readonly LoanCalculator $calculator,
        private readonly DefaultPricing $pricing,
    ) {}

    public function handle(Money $amount, CarbonImmutable $repaymentDate, CarbonImmutable $today): ChargeBreakdown
    {
        $terms = $this->pricing->terms();

        if (! $this->calculator->meetsMinimum($amount, $terms)) {
            throw new InvalidArgumentException('The amount is below the minimum advance.');
        }

        if (! $this->calculator->repaymentWindow($today)->contains($repaymentDate)) {
            throw new InvalidArgumentException('The repayment date is outside the repayment window.');
        }

        // An estimate assumes the money is received today, so interest runs from today.
        // Whether real advances count from the application or the disbursement date is
        // open question 3 in SYSTEM_DESIGN.md section 10.
        $days = $this->calculator->interestDays($today, $repaymentDate);

        return $this->calculator->charges($amount, $days, $terms);
    }
}
