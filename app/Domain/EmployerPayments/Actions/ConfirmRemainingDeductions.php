<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Marks everyone still waiting on a list as deducted (PHASES.md P2-E1). Each person is saved
 * on their own, so one that cannot be confirmed does not stop the rest.
 */
final readonly class ConfirmRemainingDeductions
{
    public function __construct(private ConfirmDeduction $confirm) {}

    /**
     * @return int How many could not be confirmed.
     *
     * @throws AuthorizationException
     */
    public function handle(DeductionSchedule $schedule, User $employerUser): int
    {
        $refused = 0;

        foreach (DeductionScheduleLine::query()->with('schedule')->where('deduction_schedule_id', $schedule->id)->whereDoesntHave('confirmation')->lazyById(100) as $line) {
            try {
                $this->confirm->handle($line, $employerUser, true);
            } catch (RepaymentRefused) {
                $refused++;
            }
        }

        return $refused;
    }
}
