<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use Brick\Money\Money;

/**
 * An amount split in the order of SYSTEM_DESIGN.md section 5.11: what a payment clears, or
 * what is still owed.
 */
final readonly class Allocation
{
    public function __construct(
        public Money $charges,
        public Money $penalties,
        public Money $principal,
    ) {}

    public function total(): Money
    {
        return $this->charges->plus($this->penalties)->plus($this->principal);
    }
}
