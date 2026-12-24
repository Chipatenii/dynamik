<?php

declare(strict_types=1);

namespace App\Domain\Applications\Data;

use App\Domain\Affordability\Enums\EmploymentType;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The employer's answers when it approves an advance (SYSTEM_DESIGN.md section 6.3).
 */
final readonly class EmployerReview
{
    public function __construct(
        public Money $netPay,
        public bool $pastProbation,
        public EmploymentType $employmentType,
        // Fixed-term contracts only.
        public ?CarbonImmutable $contractEndDate,
    ) {
        if (($employmentType === EmploymentType::FixedTerm) !== ($contractEndDate !== null)) {
            throw new InvalidArgumentException('A fixed-term contract has an end date and a permanent one does not.');
        }
    }
}
