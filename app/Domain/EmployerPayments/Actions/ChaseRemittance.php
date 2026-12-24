<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\EmployerPayments\Notifications\RemittanceNotifier;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use App\Support\Text;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * One payday's unpaid balance (PHASES.md P2-E4, SYSTEM_DESIGN.md section 6.7), with days
 * counted from payday: an alert the day after the payment was due, a warning before the
 * hold, then the hold. Each happens once per payday, so it is safe to run again. An employer
 * who has not said who was deducted gets the alerts, but no hold, as nothing is known to be owed.
 */
final readonly class ChaseRemittance
{
    public function __construct(private LoanCalculator $calculator, private RemittanceNotifier $notifier) {}

    public function handle(DeductionSchedule $schedule): void
    {
        DB::transaction(function () use ($schedule): void {
            // The list before the employer, the same order as recording a payment.
            $locked = DeductionSchedule::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($schedule->id);

            if ($locked->held_at !== null) {
                return;
            }

            $employer = Employer::query()->lockForUpdate()->findOrFail($locked->employer_id);
            $day = $this->calculator->days($locked->payday, LusakaTime::today());
            // An employer who owes nothing overall is never chased, whatever one payday shows.
            $owes = EmployerBalance::owedFor($employer->id, $locked->payday)->isPositive() && EmployerBalance::owed($employer->id)->isPositive();

            if (! $owes && ! DeductionScheduleLine::query()->where('deduction_schedule_id', $locked->id)->whereDoesntHave('confirmation')->exists()) {
                return;
            }

            if ($owes && $day >= $employer->hold_after_days) {
                $this->hold($locked, $employer);

                return;
            }

            if ($day >= $employer->hold_after_days - Config::integer('advances.hold_warning_days')) {
                if ($locked->final_alert_at === null) {
                    $locked->final_alert_at = now()->toImmutable();
                    $locked->save();
                    $this->notifier->overdue($locked, $owes ? 'final' : 'unanswered', $employer);
                }
            } elseif ($day > $employer->remittance_due_days && $locked->first_alert_at === null) {
                $locked->first_alert_at = now()->toImmutable();
                $locked->save();
                $this->notifier->overdue($locked, $owes ? 'late' : 'unanswered', $employer);
            }
        });
    }

    private function hold(DeductionSchedule $schedule, Employer $employer): void
    {
        // An inactive employer already has no new advances. It is held if it is made active
        // while it still owes this payday.
        if ($employer->status === EmployerStatus::Inactive) {
            return;
        }

        // Already on hold for another payday: one hold covers both, so lifting it does too.
        $schedule->held_at = now()->toImmutable();
        $schedule->save();

        if ($employer->status === EmployerStatus::OnHold) {
            return;
        }

        $employer->status = EmployerStatus::OnHold;
        $employer->hold_reason = Text::get('admin.hold_reason', ['days' => (string) $employer->hold_after_days, 'date' => LusakaTime::formatForText($schedule->payday)]);
        $employer->save();
        $this->notifier->overdue($schedule, 'hold', $employer);
    }
}
