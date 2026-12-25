<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Data;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * One ledger entry on a borrower's statement, with the balance after it.
 */
final readonly class StatementLine
{
    public function __construct(
        public CarbonImmutable $date,
        public string $details,
        // Positive adds to what is owed, negative takes away.
        public Money $amount,
        public Money $balance,
    ) {}
}
