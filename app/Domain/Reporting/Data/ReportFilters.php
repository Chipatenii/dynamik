<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use App\Domain\Reporting\Enums\ReportType;
use Carbon\CarbonImmutable;

/**
 * What staff asked to see. Dates are calendar dates in Lusaka, both included. Without dates,
 * arrears shows every missed repayment; the other reports always have both.
 */
final readonly class ReportFilters
{
    public function __construct(
        public ReportType $type,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?int $employerId,
    ) {}
}
