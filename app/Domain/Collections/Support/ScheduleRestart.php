<?php

declare(strict_types=1);

namespace App\Domain\Collections\Support;

use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Collections\Data\RepaymentPlan;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Enums\RepaymentKind;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Models\Repayment;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * Puts a RepaymentPlan's new schedule on an advance, and puts the old one back when the
 * payment is reversed (SYSTEM_DESIGN.md sections 5.9 to 5.11). The caller holds the
 * advance's lock.
 */
final readonly class ScheduleRestart
{
    private const AMOUNTS = ['service_fee_ngwee', 'interest_ngwee', 'total_repayment_ngwee', 'monthly_repayment_ngwee', 'tenure_months'];

    private const DATES = ['repayment_date', 'first_repayment_date', 'final_repayment_date'];

    public function __construct(private LoanCalculator $calculator) {}

    /**
     * The figures and open instalments as they are now.
     *
     * @return array{amounts: array<string, int|null>, dates: array<string, string|null>, instalments: list<array{number: int, due_date: string, amount_ngwee: int}>}
     */
    public function snapshot(Advance $advance): array
    {
        $amounts = [];
        $dates = [];

        foreach (self::AMOUNTS as $column) {
            $value = $advance->getAttribute($column);
            $amounts[$column] = is_int($value) ? $value : null;
        }

        foreach (self::DATES as $column) {
            $value = $advance->getAttribute($column);
            $dates[$column] = $value instanceof CarbonImmutable ? $value->toDateString() : null;
        }

        return ['amounts' => $amounts, 'dates' => $dates, 'instalments' => array_values($this->open($advance)->map(static fn (Instalment $instalment): array => [
            'number' => $instalment->number,
            'due_date' => $instalment->due_date->toDateString(),
            'amount_ngwee' => $instalment->amount_ngwee,
        ])->all())];
    }

    public function apply(Advance $advance, RepaymentPlan $plan): void
    {
        $charges = $this->calculator->sum($plan->accrued, $plan->newCharges->serviceFee, $plan->newCharges->interest);
        $open = $this->open($advance);
        $first = $open->first() ?? throw new LogicException('An open advance has an instalment left.');
        $rows = [];

        foreach ($plan->instalments as $index => $instalment) {
            // Ordinary part payments already on a direct advance stay counted on its one row.
            $amount = $this->calculator->sum($instalment->amount, Money::ofMinor($index === 0 ? $first->amount_paid_ngwee : 0, 'ZMW'));
            $rows[] = ['number' => $first->number + $index, 'due_date' => $instalment->dueDate->toDateString(), 'amount_ngwee' => AdvanceQuoter::ngwee($amount)];
        }

        // An interest-only payment adds its month's fee and interest to those charged so far.
        // A part repayment works all the charges out again.
        $split = $plan->kind === RepaymentKind::InterestOnly
            ? [
                $this->calculator->sum(Money::ofMinor((int) $advance->service_fee_ngwee, 'ZMW'), $plan->newCharges->serviceFee),
                $this->calculator->sum(Money::ofMinor((int) $advance->interest_ngwee, 'ZMW'), $plan->newCharges->interest),
            ]
            : (function () use ($charges, $advance): array {
                $parts = $this->calculator->splitCharges($charges, $advance->pricingTerms());

                return [$parts->serviceFee, $parts->interest];
            })();

        $advance->service_fee_ngwee = AdvanceQuoter::ngwee($split[0]);
        $advance->interest_ngwee = AdvanceQuoter::ngwee($split[1]);
        $advance->total_repayment_ngwee = AdvanceQuoter::ngwee($this->calculator->sum($advance->principal(), ...$split));
        $advance->monthly_repayment_ngwee = AdvanceQuoter::ngwee($plan->monthlyRepayment);
        $advance->final_repayment_date = $plan->finalDate();

        if ($advance->isPayroll()) {
            $advance->tenure_months = $first->number - 1 + count($rows);
        } else {
            $advance->repayment_date = $plan->finalDate();
            $advance->first_repayment_date = $plan->finalDate();
        }

        $advance->save();
        $this->replaceOpen($advance, $rows);
    }

    /**
     * @throws RepaymentRefused
     */
    public function restore(Advance $advance, Repayment $repayment): void
    {
        $before = $repayment->previous_terms ?? throw new LogicException('This repayment changed no schedule.');

        // The employer has already been sent the new amounts for this payday.
        if ($this->open($advance)->load('deductionLine')->contains(static fn (Instalment $instalment): bool => $instalment->deductionLine !== null)) {
            throw new RepaymentRefused('repayment_on_deduction_list');
        }

        foreach ($before['amounts'] as $column => $value) {
            $advance->setAttribute($column, $value);
        }

        foreach ($before['dates'] as $column => $value) {
            $advance->setAttribute($column, $value === null ? null : LusakaTime::parseDate($value)?->toDateString());
        }

        $advance->save();
        $this->replaceOpen($advance, $before['instalments']);
    }

    /**
     * Changes the open instalments to these rows. Paid instalments are never touched, and
     * AdvanceAccount::updateInstalments() then sets what is paid on each.
     *
     * @param  list<array{number: int, due_date: string, amount_ngwee: int}>  $rows
     */
    private function replaceOpen(Advance $advance, array $rows): void
    {
        $open = $this->open($advance)->keyBy('number');

        foreach ($rows as $row) {
            $instalment = $open->pull($row['number']) ?? new Instalment(['advance_id' => $advance->id, 'number' => $row['number']]);
            // What is paid is set again straight after, and never above the new amount.
            $instalment->amount_paid_ngwee = 0;
            $instalment->fill(['due_date' => $row['due_date'], 'amount_ngwee' => $row['amount_ngwee']]);
            $instalment->save();
        }

        foreach ($open as $surplus) {
            $surplus->delete();
        }
    }

    /**
     * @return Collection<int, Instalment>
     */
    private function open(Advance $advance): Collection
    {
        return Instalment::query()->where('advance_id', $advance->id)->where('status', '!=', InstalmentStatus::Paid->value)->orderBy('number')->get();
    }
}
