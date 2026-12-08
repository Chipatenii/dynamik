<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Brick\Money\Money;

/**
 * A quote's charges as the two ledger entries they are posted as (SYSTEM_DESIGN.md
 * section 4). The two always add up to the quote's charges exactly.
 */
final readonly class ChargeSplit
{
    public function __construct(
        public Money $serviceFee,
        public Money $interest,
    ) {}
}
