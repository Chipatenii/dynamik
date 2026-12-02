<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use InvalidArgumentException;

/**
 * The rates an advance is priced with (SYSTEM_DESIGN.md section 5.1). All rates are
 * integer basis points per month. Daily charges are never stored: they are worked out
 * from the monthly rate as exact fractions.
 */
final readonly class PricingTerms
{
    public function __construct(
        public int $applicationFeeBps,
        public int $serviceFeeMonthlyBps,
        public int $interestMonthlyBps,
        public int $limitShareBps,
        public int $minAmountNgwee,
    ) {
        foreach ([$applicationFeeBps, $serviceFeeMonthlyBps, $interestMonthlyBps, $limitShareBps, $minAmountNgwee] as $value) {
            if ($value < 0) {
                throw new InvalidArgumentException('Rates and amounts cannot be negative.');
            }
        }
    }

    /**
     * `r` in section 5: service fee plus interest per month.
     */
    public function monthlyChargeBps(): int
    {
        return $this->serviceFeeMonthlyBps + $this->interestMonthlyBps;
    }
}
