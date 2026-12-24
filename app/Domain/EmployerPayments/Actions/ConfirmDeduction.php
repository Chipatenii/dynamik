<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\EmployerPayments\Support\DeductionAnswers;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Support\LusakaTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The employer says whether one repayment was deducted, from payday on (PHASES.md P2-E1).
 * Sending the same answer twice changes nothing. A different answer afterwards is refused, as
 * only Accounts correct one (Innocent, 25 December 2026).
 */
final readonly class ConfirmDeduction
{
    public function __construct(private DeductionAnswers $answers) {}

    /**
     * @param  string|null  $reason  Needed when it was not deducted.
     *
     * @throws AuthorizationException
     * @throws RepaymentRefused
     */
    public function handle(DeductionScheduleLine $line, User $employerUser, bool $deducted, ?string $reason = null): DeductionConfirmation
    {
        $schedule = $line->schedule;

        if ($employerUser->type !== UserType::Employer || ! $employerUser->is_active
            || ! EmployerUser::query()->where('user_id', $employerUser->id)->where('employer_id', $schedule->employer_id)->exists()) {
            throw new AuthorizationException('Only the employer whose list it is can answer it.');
        }

        if ($schedule->payday->toDateString() > LusakaTime::today()->toDateString()) {
            throw new RepaymentRefused('deduction_before_payday');
        }

        if (! $deducted && ($reason === null || $reason === '')) {
            throw new RepaymentRefused('deduction_reason_required');
        }

        return DB::transaction(function () use ($line, $employerUser, $deducted, $reason): DeductionConfirmation {
            $locked = Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($line->advance_id);
            $answered = DeductionAnswers::live($line);

            if ($answered !== null) {
                return $answered->deducted === $deducted ? $answered : throw new RepaymentRefused('deduction_answered');
            }

            return $this->answers->record($locked, $line, $employerUser->id, $deducted, $deducted ? null : $reason);
        });
    }
}
