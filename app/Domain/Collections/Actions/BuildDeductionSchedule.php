<?php

declare(strict_types=1);

namespace App\Domain\Collections\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Enums\InstalmentStatus;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Collections\Notifications\DeductionListMail;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\LoanEngine\LoanCalculator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Builds a payroll employer's deduction list for one payday: one line per instalment due
 * that day on its paid-out payroll advances (SYSTEM_DESIGN.md sections 4 and 7, PHASES.md
 * P1-C5). Safe to run again: the list is made once per employer and payday, and a rerun
 * only adds instalments not yet on it, such as a payout recorded a day late.
 */
final readonly class BuildDeductionSchedule
{
    public function __construct(private LoanCalculator $calculator) {}

    public function handle(Employer $employer, CarbonImmutable $payday): DeductionSchedule
    {
        return DB::transaction(function () use ($employer, $payday): DeductionSchedule {
            $schedule = DeductionSchedule::query()->withoutGlobalScopes()->lockForUpdate()
                ->where('employer_id', $employer->id)
                ->whereDate('payday', $payday->toDateString())
                ->first();

            if ($schedule === null) {
                $schedule = DeductionSchedule::query()->create([
                    'employer_id' => $employer->id,
                    'payday' => $payday->toDateString(),
                    'total_ngwee' => 0,
                    'built_at' => now(),
                ]);
            }

            $instalments = Instalment::query()
                ->with('advance:id,borrower_id')
                ->whereDate('due_date', $payday->toDateString())
                // One already paid another way is not deducted again.
                ->where('status', InstalmentStatus::Due->value)
                ->whereDoesntHave('deductionLine')
                ->whereIn('advance_id', Advance::query()->withoutGlobalScopes()
                    ->select('id')
                    ->where('employer_id', $employer->id)
                    ->where('repayment_method', RepaymentMethod::PayrollDeduction->value)
                    ->whereIn('status', [AdvanceStatus::Active->value, AdvanceStatus::Overdue->value]))
                ->orderBy('id')
                ->get();

            $total = Money::ofMinor($schedule->total_ngwee, 'ZMW');

            foreach ($instalments as $instalment) {
                DeductionScheduleLine::query()->create([
                    'deduction_schedule_id' => $schedule->id,
                    'instalment_id' => $instalment->id,
                    'advance_id' => $instalment->advance_id,
                    'borrower_id' => $instalment->advance->borrower_id,
                    'amount_ngwee' => $instalment->amount_ngwee,
                ]);
                $total = $this->calculator->sum($total, Money::ofMinor($instalment->amount_ngwee, 'ZMW'));
            }

            $schedule->total_ngwee = $total->getMinorAmount()->toInt();
            // Told once. Someone added later is on the list when the employer opens it.
            if ($schedule->sent_at === null && ! $total->isZero()) {
                $schedule->sent_at = now()->toImmutable();
                $this->tellEmployer($schedule);
            }

            $schedule->save();

            return $schedule;
        });
    }

    private function tellEmployer(DeductionSchedule $schedule): void
    {
        $users = User::query()
            ->where('type', UserType::Employer->value)
            ->where('is_active', true)
            ->whereNotNull('email')
            ->whereIn('id', EmployerUser::query()->where('employer_id', $schedule->employer_id)->select('user_id'))
            ->get();

        foreach ($users as $user) {
            Mail::to((string) $user->email)->queue((new DeductionListMail($schedule, route('employer.deductions.index')))->afterCommit());
        }
    }
}
