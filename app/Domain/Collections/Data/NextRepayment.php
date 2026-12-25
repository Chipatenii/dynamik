<?php

declare(strict_types=1);

namespace App\Domain\Collections\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * What a borrower repays next on one advance.
 */
final readonly class NextRepayment
{
    public function __construct(
        public Money $amount,
        public CarbonImmutable $dueOn,
        public bool $late,
    ) {}
}
