<?php

declare(strict_types=1);

namespace App\Domain\Collections\Data;

use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\LoanEngine\Data\Allocation;
use App\Domain\LoanEngine\Data\ChargeSplit;
use App\Domain\LoanEngine\Data\Instalment;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * A payment that starts new terms, and the schedule that follows it (SYSTEM_DESIGN.md
 * sections 5.9 and 5.10). Shown to the borrower first, and worked out again when Accounts
 * record the money.
 */
final readonly class RepaymentPlan
{
    /**
     * @param  Allocation  $clears  What the payment clears, without the fee.
     * @param  Money  $fee  The new application fee, for interest-only.
     * @param  Money  $carried  The amount still borrowed afterwards.
     * @param  CarbonImmutable  $startOn  The day the new charges run from.
     * @param  ChargeSplit  $newCharges  The charges on the new terms.
     * @param  Money  $accrued  All charges up to this payment.
     * @param  list<Instalment>  $instalments  What is left to pay, numbered from 1.
     */
    public function __construct(
        public RepaymentKind $kind,
        public Money $amount,
        public Allocation $clears,
        public Money $fee,
        public Money $carried,
        public CarbonImmutable $startOn,
        public ChargeSplit $newCharges,
        public Money $accrued,
        public Money $monthlyRepayment,
        public array $instalments,
    ) {}

    public function finalDate(): CarbonImmutable
    {
        return $this->instalments[count($this->instalments) - 1]->dueDate;
    }
}
