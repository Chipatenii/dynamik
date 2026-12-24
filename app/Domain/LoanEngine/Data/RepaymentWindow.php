<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use App\Support\LusakaTime;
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
        // Calendar days, as a date read from the database is midnight UTC, not Lusaka.
        $day = $date->setTimezone(LusakaTime::TIMEZONE)->toDateString();

        return $day >= $this->earliest->toDateString() && $day <= $this->latest->toDateString();
    }
}
