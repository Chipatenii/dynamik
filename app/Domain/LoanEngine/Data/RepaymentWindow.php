<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Carbon\CarbonImmutable;

/**
 * The repayment dates the calendar offers, SYSTEM_DESIGN.md section 5.3.
 * Both ends are included and both are midnight in Lusaka.
 */
final readonly class RepaymentWindow
{
    public function __construct(
        public CarbonImmutable $earliest,
        public CarbonImmutable $latest,
    ) {}

    public function contains(CarbonImmutable $date): bool
    {
        return $date->greaterThanOrEqualTo($this->earliest)
            && $date->lessThanOrEqualTo($this->latest);
    }
}
