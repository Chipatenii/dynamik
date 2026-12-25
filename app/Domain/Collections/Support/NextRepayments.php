<?php

declare(strict_types=1);

namespace App\Domain\Collections\Support;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Data\NextRepayment;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The next repayment on an advance, for the dashboard and the reminders (PHASES.md P2-12 and
 * P2-13).
 */
final readonly class NextRepayments
{
    public function __construct(private LoanCalculator $calculator) {}

    /**
     * Null once nothing is left to repay, or while the last one waits for the employer's
     * answer. Load instalments.deductionLine.confirmation first when there are several.
     */
    public function for(Advance $advance, CarbonImmutable $today): ?NextRepayment
    {
        $advance->loadMissing('instalments.deductionLine.confirmation');
        $date = $today->toDateString();
        // Once payday comes, a listed repayment is out of the borrower's hands until the
        // employer says whether it was deducted (SYSTEM_DESIGN.md section 6.7).
        $unpaid = $advance->instalments->sortBy('number')
            ->filter(static fn (Instalment $row): bool => $row->status === InstalmentStatus::Due && ! ($row->due_date->toDateString() < $date && self::unanswered($row)))
            ->values();
        $first = $unpaid->first();

        if ($first === null) {
            return null;
        }

        $late = $advance->status === AdvanceStatus::Overdue && ($first->due_date->toDateString() < $date || $first->deductionLine?->confirmation !== null);
        $due = $late ? $unpaid->filter(static fn (Instalment $row): bool => $row->due_date->toDateString() <= $date && ! self::unanswered($row)) : new Collection([$first]);

        return new NextRepayment($this->amount($advance, $due), $first->due_date, $late);
    }

    /**
     * What is left to pay on one repayment.
     */
    public function left(Advance $advance, Instalment $instalment): Money
    {
        return $this->amount($advance, new Collection([$instalment]));
    }

    public static function unanswered(Instalment $instalment): bool
    {
        return $instalment->deductionLine !== null && $instalment->deductionLine->confirmation === null;
    }

    /**
     * @param  Collection<int, Instalment>  $instalments
     */
    private function amount(Advance $advance, Collection $instalments): Money
    {
        // A direct advance has one repayment, and any late penalties are paid with it.
        if (! $advance->isPayroll()) {
            return Ledger::balance($advance->id);
        }

        return $this->calculator->sum(...$instalments
            ->map(static fn (Instalment $row): Money => Money::ofMinor($row->amount_ngwee, 'ZMW')->minus(Money::ofMinor($row->amount_paid_ngwee, 'ZMW')))->values()->all());
    }
}
