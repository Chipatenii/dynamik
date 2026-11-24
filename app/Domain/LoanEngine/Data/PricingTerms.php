<?php

declare(strict_types=1);

namespace App\Domain\LoanEngine\Data;

use InvalidArgumentException;

/**
 * The pricing numbers a calculation reads, never constants in code
 * (SYSTEM_DESIGN.md section 5). A real advance takes them from its pricing
 * snapshot; the public estimator takes the defaults in config/pricing.php.
 */
final readonly class PricingTerms
{
    public function __construct(
        public int $feeBps,
        public int $dailyRateBps,
        public int $minAmountNgwee,
    ) {
        if ($feeBps < 0 || $feeBps > 10_000) {
            throw new InvalidArgumentException('The fee must be between 0 and 10000 basis points.');
        }

        if ($dailyRateBps < 0) {
            throw new InvalidArgumentException('The daily rate cannot be negative.');
        }

        if ($minAmountNgwee < 0) {
            throw new InvalidArgumentException('The minimum amount cannot be negative.');
        }
    }
}
