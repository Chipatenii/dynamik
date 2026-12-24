<?php

declare(strict_types=1);

namespace App\Domain\Collections\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Support\AdvanceAccount;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Moves a direct settlement advance past its due date to Overdue and adds the daily penalty
 * from day 4, up to the amount borrowed (SYSTEM_DESIGN.md section 5.8). Adds only the days
 * that are missing, so a rerun charges nothing twice and a missed night is caught up.
 *
 * Payroll advances are left alone. Their borrowers are late only once the employer says an
 * instalment was not deducted (DYN-CR-003), and whether penalties then apply is an open
 * question for the client (Innocent, 24 December 2026).
 */
final readonly class MarkAdvanceOverdue
{
    public function __construct(
        private AdvanceAccount $account,
        private LoanCalculator $calculator,
        private AdvanceNotifier $notifier,
    ) {}

    public function handle(Advance $advance): Advance
    {
        return DB::transaction(function () use ($advance): Advance {
            $locked = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($advance->id);
            $due = $locked->final_repayment_date;
            $today = LusakaTime::today();

            if ($locked->isPayroll() || $due === null || ! in_array($locked->status, [AdvanceStatus::Active, AdvanceStatus::Overdue], true)) {
                return $locked;
            }

            $daysLate = $this->calculator->days($due, $today);

            if ($daysLate < 1) {
                return $locked;
            }

            if ($locked->status === AdvanceStatus::Active) {
                $locked = AdvanceTransitions::move($locked, AdvanceStatus::Overdue, null, null, static function (): void {});
                $this->notifier->moved($locked, AdvanceStatus::Overdue);
            }

            $charged = $this->account->penalties($locked)->map(static fn (LedgerEntry $entry): string => $entry->effective_date->toDateString())->all();
            $grace = Config::integer('advances.penalty_grace_days');

            for ($day = 1; $day <= $daysLate - $grace; $day++) {
                $date = $today->subDays($daysLate - $grace - $day);

                // Each day adds what brings the total to the exact figure so far, so daily
                // rounding never builds up (CLAUDE.md section 4, rule 5).
                $amount = $this->calculator->penalties($locked->principal(), $day, $locked->pricingTerms())
                    ->minus($this->calculator->penalties($locked->principal(), $day - 1, $locked->pricingTerms()));

                if ($amount->isZero() || in_array($date->toDateString(), $charged, true)) {
                    continue;
                }

                // A day whose penalty was reversed and is charged again gets the next number.
                $times = LedgerEntry::query()->where('advance_id', $locked->id)->where('entry_type', LedgerEntryType::PenaltyCharged->value)->whereDate('effective_date', $date->toDateString())->count();
                Ledger::post($locked->id, LedgerEntryType::PenaltyCharged, $amount, $date, null, "penalty:{$locked->id}:{$date->toDateString()}:{$times}");
            }

            return $locked;
        });
    }
}
