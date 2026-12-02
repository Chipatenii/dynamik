<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use InvalidArgumentException;

/**
 * An employer's payroll settings (SYSTEM_DESIGN.md section 5.4).
 */
final readonly class PayrollTerms
{
    public function __construct(
        // 1 to 31. In a month without that day, payday is the month's last day.
        public int $paydayOfMonth,
        // The first deduction is the first payday at least this many days after payout.
        public int $cutoffDays,
        public int $maxTenureMonths,
    ) {
        if ($paydayOfMonth < 1 || $paydayOfMonth > 31) {
            throw new InvalidArgumentException('Payday must be a day of the month from 1 to 31.');
        }

        if ($cutoffDays < 0) {
            throw new InvalidArgumentException('The cut-off cannot be negative.');
        }

        if ($maxTenureMonths < 1) {
            throw new InvalidArgumentException('The maximum tenure is at least 1 month.');
        }
    }
}
