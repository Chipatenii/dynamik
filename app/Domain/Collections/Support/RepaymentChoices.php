<?php

declare(strict_types=1);

namespace App\Domain\Collections\Support;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Data\RepaymentChoice;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Enums\RepaymentRequestType;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * What a borrower can repay today and what each choice does (SYSTEM_DESIGN.md sections 5.6,
 * 5.9 and 5.10). Refuses the same things RecordRepayment would.
 */
final readonly class RepaymentChoices
{
    public function __construct(
        private AdvanceAccount $account,
        private RepaymentPlanner $planner,
        private LoanCalculator $calculator,
    ) {}

    /**
     * @throws RepaymentRefused
     */
    public function choose(Advance $advance, RepaymentRequestType $type, ?Money $amount, ?RepaymentKind $tenure, CarbonImmutable $today): RepaymentChoice
    {
        if ($type === RepaymentRequestType::InterestOnly) {
            $plan = $this->planner->interestOnly($advance, $today);

            return new RepaymentChoice($type, $plan->amount, $plan->clears, $plan);
        }

        if ($this->account->closedForEarlyRepayment($advance, $today)) {
            throw new RepaymentRefused('repayment_closed');
        }

        if ($advance->isPayroll() && $this->account->waitingForDeduction($advance)) {
            throw new RepaymentRefused('repayment_deduction_waiting');
        }

        $owed = $this->account->owed($advance, $today);

        if ($type === RepaymentRequestType::Full) {
            return new RepaymentChoice($type, $owed->total(), $owed);
        }

        if ($amount === null || ! $amount->isPositive()) {
            throw new RepaymentRefused('repayment_amount_positive');
        }

        if ($advance->isPayroll()) {
            if ($tenure === null) {
                throw new RepaymentRefused('repayment_tenure_required');
            }

            $plan = $this->planner->earlyPart($advance, $amount, $tenure, $today, $today);

            return new RepaymentChoice($type, $amount, $plan->clears, $plan, $tenure);
        }

        if (! $amount->isLessThan($owed->total())) {
            throw new RepaymentRefused('repayment_part_is_full', ['amount' => MoneyFormatter::format($owed->total())]);
        }

        return new RepaymentChoice($type, $amount, $this->calculator->allocate($amount, $owed), left: $this->planner->directPart($advance, $amount, $today)->monthlyRepayment ?? Ledger::balance($advance->id)->minus($amount));
    }
}
