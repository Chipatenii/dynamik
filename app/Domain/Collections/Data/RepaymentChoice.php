<?php

declare(strict_types=1);

namespace App\Domain\Collections\Data;

use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestType;
use App\Domain\LoanEngine\Data\Allocation;
use Brick\Money\Money;

/**
 * One way to repay, with its exact amounts, before the borrower confirms it.
 */
final readonly class RepaymentChoice
{
    /**
     * @param  RepaymentPlan|null  $plan  The new schedule, for interest-only and early part repayments.
     * @param  Money|null  $left  What is still owed on the same date, for part of a direct advance.
     */
    public function __construct(
        public RepaymentRequestType $type,
        public Money $amount,
        public Allocation $clears,
        public ?RepaymentPlan $plan = null,
        public ?RepaymentKind $tenure = null,
        public ?Money $left = null,
    ) {}
}
