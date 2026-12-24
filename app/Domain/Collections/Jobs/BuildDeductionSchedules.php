<?php

declare(strict_types=1);

namespace App\Domain\Collections\Jobs;

use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\LoanEngine\LoanCalculator;
use App\Support\LusakaTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Daily (SYSTEM_DESIGN.md section 7): finds each payroll employer whose cut-off for its next
 * payday has passed and queues that payday's deduction list. Once the cut-off has passed,
 * no new payout can have its first deduction on that payday (section 5.4), so the list is
 * complete. It is queued every day until payday, and each run only adds what is missing.
 */
final class BuildDeductionSchedules implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(LoanCalculator $calculator): void
    {
        $today = LusakaTime::today();

        $employers = Employer::query()
            // A hold stops new advances only, so deductions carry on (section 6.7).
            ->whereIn('status', [EmployerStatus::Active->value, EmployerStatus::OnHold->value])
            ->where('repayment_method', RepaymentMethod::PayrollDeduction->value)
            ->get();

        foreach ($employers as $employer) {
            $payday = $calculator->paydayIn($today, $employer->payday_day);

            if ($payday->lessThan($today)) {
                $payday = $calculator->paydayIn($today->startOfMonth()->addMonthNoOverflow(), $employer->payday_day);
            }

            if ($calculator->days($today, $payday) < $employer->payroll_cutoff_days) {
                BuildEmployerDeductionSchedule::dispatch($employer->id, $payday->toDateString());
            }
        }
    }
}
