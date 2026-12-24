<?php

declare(strict_types=1);

namespace App\Domain\Collections\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\Data\Allocation;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * What a paid-out advance owes on a date, from its ledger, its repayments and LoanCalculator
 * (SYSTEM_DESIGN.md sections 5.6, 5.8 and 5.11). Callers that write hold the advance's lock.
 */
final readonly class AdvanceAccount
{
    public function __construct(private LoanCalculator $calculator) {}

    /**
     * What settles the advance in full on this date: charges for the days used, penalties up
     * to that day and the amount borrowed, less what was paid.
     */
    public function owed(Advance $advance, CarbonImmutable $on): Allocation
    {
        $paid = $this->paid($advance);
        $penalties = $this->calculator->sum(...$this->penalties($advance)
            ->filter(static fn (LedgerEntry $entry): bool => $entry->effective_date->toDateString() <= $on->toDateString())
            ->map(static fn (LedgerEntry $entry): Money => Money::ofMinor($entry->amount_ngwee, 'ZMW'))->values()->all());

        return new Allocation(
            charges: $this->accrued($advance, $on)->minus($paid->charges),
            penalties: $penalties->minus($paid->penalties),
            principal: $advance->principal()->minus($paid->principal),
        );
    }

    /**
     * What is due now without settling early. For direct settlement that is everything, as a
     * part payment is allowed at any time. For payroll it is the instalments whose payday came.
     */
    public function payableWithoutSettling(Advance $advance, CarbonImmutable $on): Money
    {
        if (! $advance->isPayroll()) {
            return $this->owed($advance, $on)->total();
        }

        $due = [];

        foreach ($this->instalments($advance) as $instalment) {
            if ($instalment->due_date->toDateString() <= $on->toDateString()) {
                $due[] = Money::ofMinor($instalment->amount_ngwee, 'ZMW')->minus(Money::ofMinor($instalment->amount_paid_ngwee, 'ZMW'));
            }
        }

        return $this->calculator->sum(...$due);
    }

    /**
     * Section 5.10: no early repayment from the cut-off until payday, so it never lands in
     * the same month as a deduction.
     */
    public function closedForEarlyRepayment(Advance $advance, CarbonImmutable $today): bool
    {
        if (! $advance->isPayroll()) {
            return false;
        }

        foreach ($this->instalments($advance) as $instalment) {
            $days = $this->calculator->days($today, $instalment->due_date);

            if ($instalment->status === InstalmentStatus::Due && $days >= 0) {
                return $days <= $advance->payrollTerms()->cutoffDays;
            }
        }

        return false;
    }

    /**
     * An unpaid repayment is on a deduction list and the employer has not said whether it was
     * deducted, so repaying early could pay it twice (Innocent, 25 December 2026).
     */
    public function waitingForDeduction(Advance $advance): bool
    {
        return DeductionScheduleLine::query()
            ->where('advance_id', $advance->id)
            ->whereDoesntHave('confirmation')
            ->whereRelation('instalment', 'status', InstalmentStatus::Due->value)
            ->exists();
    }

    /**
     * Penalties that still count.
     *
     * @return Collection<int, LedgerEntry>
     */
    public function penalties(Advance $advance): Collection
    {
        return LedgerEntry::query()
            ->where('advance_id', $advance->id)
            ->where('entry_type', LedgerEntryType::PenaltyCharged->value)
            ->whereNotIn('id', LedgerEntry::query()->select('reverses_entry_id')->where('advance_id', $advance->id)->whereNotNull('reverses_entry_id'))
            ->orderBy('id')
            ->get();
    }

    /**
     * Shares what was paid on charges and the amount borrowed over the instalments, oldest
     * first, after each deduction the employer confirmed has paid its own. Worked out again from the repayments each time, so a reversal needs nothing more.
     * Payments that started new terms already changed the instalments, so they are not shared.
     */
    public function updateInstalments(Advance $advance): void
    {
        $paid = $this->paid($advance, standardOnly: true);
        $instalments = $this->instalments($advance);
        $deducted = DeductionConfirmation::query()->whereIn('instalment_id', $instalments->modelKeys())->where('deducted', true)->whereNull('corrected_at')->pluck('instalment_id')->all();
        $left = $paid->charges->plus($paid->principal)->minus($this->calculator->sum(...array_values($instalments
            ->filter(static fn (Instalment $instalment): bool => in_array($instalment->id, $deducted, true))
            ->map(static fn (Instalment $instalment): Money => Money::ofMinor($instalment->amount_ngwee, 'ZMW'))->all())));

        foreach ($instalments as $instalment) {
            $amount = Money::ofMinor($instalment->amount_ngwee, 'ZMW');

            if (in_array($instalment->id, $deducted, true)) {
                $share = $amount;
            } else {
                $share = $left->isGreaterThan($amount) ? $amount : $left;
                $left = $left->minus($share);
            }

            $instalment->amount_paid_ngwee = AdvanceQuoter::ngwee($share);
            $instalment->status = match (true) {
                $share->isEqualTo($amount) => InstalmentStatus::Paid,
                $advance->status === AdvanceStatus::Repaid => InstalmentStatus::Settled,
                default => InstalmentStatus::Due,
            };
            $instalment->save();
        }
    }

    /**
     * The balance on the ledger. After settling it must be exactly zero.
     */
    public function assertCleared(Advance $advance): void
    {
        if (! Ledger::balance($advance->id)->isZero()) {
            throw new LogicException("Advance {$advance->id} was settled but its ledger does not add up to zero.");
        }
    }

    /**
     * Charges for the days used, never more than the schedule's.
     */
    public function accrued(Advance $advance, CarbonImmutable $on): Money
    {
        $payoutDate = $advance->payout_date ?? throw new LogicException('Only a paid-out advance has charges.');
        $terms = $advance->pricingTerms();
        $nothing = Money::zero('ZMW');
        $restart = Repayment::live($advance->id)->where('kind', '!=', RepaymentKind::Standard->value)->orderByDesc('id')->first();

        if ($restart !== null) {
            return $this->accruedSince($advance, $restart, $on);
        }

        if ($advance->isPayroll()) {
            $quote = $this->calculator->payroll($advance->principal(), $payoutDate, (int) $advance->tenure_months, $advance->payrollTerms(), $terms);

            return $this->calculator->payrollSettlement($quote, $on, $nothing, $terms)->minus($quote->amount);
        }

        $quote = $this->calculator->nonPayroll($advance->principal(), $payoutDate, $advance->repayment_date ?? throw new LogicException('A direct settlement advance has a repayment date.'), $terms);

        return $this->calculator->nonPayrollSettlement($quote, $on, $nothing, $terms)->minus($quote->amount);
    }

    /**
     * The charges on the schedule as it stands.
     */
    public function scheduledCharges(Advance $advance): Money
    {
        return $this->calculator->sum(Money::ofMinor((int) $advance->service_fee_ngwee, 'ZMW'), Money::ofMinor((int) $advance->interest_ngwee, 'ZMW'));
    }

    /**
     * The first day the current charges of a direct advance run from: payout, or the old due
     * date after an interest-only payment, which may still be ahead.
     */
    public function chargesRunFrom(Advance $advance): CarbonImmutable
    {
        return $this->lastInterestOnly($advance)->terms_start_on ?? $advance->payout_date ?? throw new LogicException('Only a paid-out advance has charges.');
    }

    /**
     * Days of a direct advance's charges not used yet on this date. After an interest-only
     * payment the month counts as 30 days, whatever its length (SYSTEM_DESIGN.md section 5.9).
     */
    public function chargeDaysLeft(Advance $advance, CarbonImmutable $on): int
    {
        $start = $this->chargesRunFrom($advance);
        $due = $advance->final_repayment_date ?? throw new LogicException('A paid-out advance has a due date.');
        $all = $this->lastInterestOnly($advance) === null ? $this->calculator->days($start, $due) : LoanCalculator::DAYS_PER_MONTH;

        return $all - max(0, min($this->calculator->days($start, $on), $all));
    }

    private function lastInterestOnly(Advance $advance): ?Repayment
    {
        return Repayment::live($advance->id)->where('kind', RepaymentKind::InterestOnly->value)->orderByDesc('id')->first();
    }

    /**
     * Charges after an interest-only payment, part of a direct advance repaid or an early part repayment: all those paid up to
     * then, which cleared everything due, and those used on the new terms since.
     */
    private function accruedSince(Advance $advance, Repayment $restart, CarbonImmutable $on): Money
    {
        $terms = $advance->pricingTerms();
        $carried = Money::ofMinor((int) $restart->terms_principal_ngwee, 'ZMW');
        $start = $restart->terms_start_on ?? throw new LogicException('A repayment that starts new terms has their start date.');
        $before = Money::ofMinor((int) Repayment::live($advance->id)->where('id', '<=', $restart->id)->sum('charges_ngwee'), 'ZMW');

        if ($restart->kind === RepaymentKind::PartDirect) {
            $left = $this->chargeDaysLeft($advance, $start);
            $days = $on->toDateString() >= $advance->final_repayment_date?->toDateString() ? $left : max(0, min($this->calculator->days($start, $on), $left));

            return $before->plus($this->calculator->chargesOnRest($carried, $days, $this->scheduledCharges($advance)->minus($before), $terms));
        }

        if ($restart->kind === RepaymentKind::InterestOnly) {
            return $before->plus($this->calculator->interestOnlyAccrued($carried, $start, $on, $terms));
        }

        $quote = $this->calculator->payroll($carried, $start, (int) $restart->terms_instalments, $advance->payrollTerms(), $terms);

        return $before->plus($this->calculator->payrollSettlement($quote, $on, Money::zero('ZMW'), $terms)->minus($carried));
    }

    /**
     * What was paid. Fees paid with an interest-only payment are kept apart.
     */
    public function paid(Advance $advance, bool $standardOnly = false): Allocation
    {
        $repayments = Repayment::live($advance->id)
            ->when($standardOnly, static fn (Builder $query) => $query->where('kind', RepaymentKind::Standard->value))
            ->get();
        $sum = fn (string $column): Money => $this->calculator->sum(...$repayments
            ->map(static fn (Repayment $repayment): Money => Money::ofMinor($repayment->getAttribute($column), 'ZMW'))->values()->all());

        return new Allocation($sum('charges_ngwee'), $sum('penalties_ngwee'), $sum('principal_ngwee'));
    }

    /**
     * @return Collection<int, Instalment>
     */
    private function instalments(Advance $advance): Collection
    {
        return Instalment::query()->where('advance_id', $advance->id)->orderBy('number')->get();
    }
}
