<?php

declare(strict_types=1);

namespace App\Domain\Collections\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Data\RepaymentPlan;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Decisioning\Support\ContractEnd;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\LoanEngine\Data\Allocation;
use App\Domain\LoanEngine\Data\Instalment as QuotedInstalment;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Works out interest-only payments and part repayments (SYSTEM_DESIGN.md sections 5.9 to
 * 5.11). Used for what the borrower is shown and again when the money is recorded, so
 * both follow the same rules. Writes nothing.
 */
final readonly class RepaymentPlanner
{
    public function __construct(private AdvanceAccount $account, private LoanCalculator $calculator) {}

    /**
     * Pays the charges to the due date and a new application fee, and moves the amount still
     * borrowed one month on.
     *
     * @param  CarbonImmutable  $on  The day the money is or was received.
     *
     * @throws RepaymentRefused
     */
    public function interestOnly(Advance $advance, CarbonImmutable $on): RepaymentPlan
    {
        if ($advance->isPayroll()) {
            throw new RepaymentRefused('repayment_interest_only_direct');
        }

        $due = $advance->final_repayment_date ?? throw new LogicException('A paid-out advance has a due date.');

        if (! in_array($advance->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true) || $on->toDateString() > $due->toDateString()) {
            throw new RepaymentRefused('repayment_interest_only_late');
        }

        $terms = $advance->pricingTerms();
        $paid = $this->account->paid($advance);
        $carried = $advance->principal()->minus($paid->principal);
        $charges = $this->account->scheduledCharges($advance)->minus($paid->charges);
        $quote = $this->calculator->interestOnly($carried, $due, $terms);

        // Someone who left has no contract for the new due date to fall in.
        $left = Borrower::query()->withoutGlobalScopes()->whereKey($advance->borrower_id)->where('account_status', AccountStatus::Left->value)->exists();

        if ($left || ! ContractEnd::allows($advance->affordability, $quote->repaymentDate)) {
            throw new RepaymentRefused('repayment_interest_only_contract');
        }

        $nothing = Money::zero('ZMW');

        return new RepaymentPlan(
            kind: RepaymentKind::InterestOnly,
            amount: $charges->plus($quote->applicationFee),
            clears: new Allocation($charges, $nothing, $nothing),
            fee: $quote->applicationFee,
            carried: $carried,
            startOn: $quote->payoutDate,
            newCharges: $this->calculator->chargeSplit($quote, $terms),
            accrued: $this->account->scheduledCharges($advance),
            monthlyRepayment: $quote->totalRepayment,
            instalments: [new QuotedInstalment(number: 1, dueDate: $quote->repaymentDate, amount: $quote->totalRepayment)],
        );
    }

    /**
     * Repays part of a direct advance before its due date. The charges for the days left are
     * worked out again on what is still borrowed, and the due date stays. Nothing is returned
     * when the charges stay as they are: on or after the due date, when the payment does not
     * reach the amount borrowed, or when it settles the advance.
     *
     * @param  CarbonImmutable  $on  The day the money counts from.
     */
    public function directPart(Advance $advance, Money $amount, CarbonImmutable $on): ?RepaymentPlan
    {
        $due = $advance->final_repayment_date ?? throw new LogicException('A paid-out advance has a due date.');

        if ($advance->isPayroll() || $on->toDateString() >= $due->toDateString()) {
            return null;
        }

        $owed = $this->account->owed($advance, $on);

        if (! $amount->isLessThan($owed->total())) {
            return null;
        }

        $clears = $this->calculator->allocate($amount, $owed);

        if ($clears->principal->isZero()) {
            return null;
        }

        $terms = $advance->pricingTerms();
        $carried = $owed->principal->minus($clears->principal);
        $accrued = $this->account->accrued($advance, $on);
        $start = $this->account->chargesRunFrom($advance);
        $charges = $this->calculator->chargesOnRest($carried, $this->account->chargeDaysLeft($advance, $on), $this->account->scheduledCharges($advance)->minus($accrued), $terms);
        $left = $this->calculator->sum($carried, $charges);

        return new RepaymentPlan(
            kind: RepaymentKind::PartDirect,
            amount: $amount,
            clears: $clears,
            fee: Money::zero('ZMW'),
            carried: $carried,
            startOn: $start->greaterThan($on) ? $start : $on,
            newCharges: $this->calculator->splitCharges($charges, $terms),
            accrued: $accrued,
            monthlyRepayment: $left,
            instalments: [new QuotedInstalment(number: 1, dueDate: $due, amount: $left)],
        );
    }

    /**
     * Repays part of a payroll advance before payday, and spreads what is left over the same
     * paydays or fewer.
     *
     * @param  CarbonImmutable  $on  The day the money counts from.
     *
     * @throws RepaymentRefused
     */
    public function earlyPart(Advance $advance, Money $amount, RepaymentKind $kind, CarbonImmutable $on, CarbonImmutable $today): RepaymentPlan
    {
        if (! $advance->isPayroll() || ! $kind->isEarlyPart()) {
            throw new RepaymentRefused('repayment_tenure_payroll_only');
        }

        $open = Instalment::query()->where('advance_id', $advance->id)->where('status', InstalmentStatus::Due->value)->orderBy('number')->get();
        $next = $open->first() ?? throw new LogicException('An open advance has an instalment left.');

        if ($next->due_date->toDateString() <= $today->toDateString()) {
            throw new RepaymentRefused('repayment_due_first');
        }

        if ($this->account->closedForEarlyRepayment($advance, $today)) {
            throw new RepaymentRefused('repayment_after_payday');
        }

        if ($this->account->waitingForDeduction($advance)) {
            throw new RepaymentRefused('repayment_deduction_waiting');
        }

        $current = Money::ofMinor($next->amount_ngwee, 'ZMW');

        if ($amount->isLessThan($current)) {
            throw new RepaymentRefused('repayment_part_minimum', ['amount' => MoneyFormatter::format($current)]);
        }

        $owed = $this->account->owed($advance, $on);

        if (! $amount->isLessThan($owed->total())) {
            throw new RepaymentRefused('repayment_part_is_full', ['amount' => MoneyFormatter::format($owed->total())]);
        }

        $terms = $advance->pricingTerms();
        $clears = $this->calculator->allocate($amount, $owed);
        $carried = $owed->principal->minus($clears->principal);
        $quote = $this->calculator->rescheduled($carried, $on, $open->count(), $kind === RepaymentKind::ShortenTenure ? $current : null, $advance->payrollTerms(), $terms);

        if ($quote->firstDeductionDate->toDateString() !== $next->due_date->toDateString()) {
            throw new LogicException("The new schedule for advance {$advance->id} does not start on its next payday.");
        }

        return new RepaymentPlan(
            kind: $kind,
            amount: $amount,
            clears: $clears,
            fee: Money::zero('ZMW'),
            carried: $carried,
            startOn: $on,
            newCharges: $this->calculator->chargeSplit($quote, $terms),
            accrued: $this->account->accrued($advance, $on),
            monthlyRepayment: $quote->monthlyRepayment(),
            instalments: $quote->instalments,
        );
    }
}
