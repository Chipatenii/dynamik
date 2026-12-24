<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Applications\Models\Advance;
use App\Domain\Collections\Actions\ReverseRepayment;
use App\Domain\Collections\Exceptions\RepaymentRefused;
use App\Domain\Collections\Models\DeductionConfirmation;
use App\Domain\Collections\Models\DeductionScheduleLine;
use App\Domain\Collections\Models\Repayment;
use App\Domain\EmployerPayments\Support\DeductionAnswers;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts change an answer the employer got wrong, with a reason (Innocent, 25 December
 * 2026). The first answer is kept, and money entries are reversed, never edited.
 */
final readonly class CorrectDeduction
{
    public function __construct(private DeductionAnswers $answers, private ReverseRepayment $reverse) {}

    /**
     * @param  bool  $deducted  The right answer. Sending it twice changes nothing.
     *
     * @throws AuthorizationException
     * @throws RepaymentRefused
     */
    public function handle(DeductionScheduleLine $line, User $accountsUser, bool $deducted, string $reason): DeductionConfirmation
    {
        if (! $accountsUser->can(StaffPermission::RecordRepayments->value)) {
            throw new AuthorizationException('Only Accounts can correct a deduction.');
        }

        return DB::transaction(function () use ($line, $accountsUser, $deducted, $reason): DeductionConfirmation {
            Advance::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($line->advance_id);
            $answer = DeductionAnswers::live($line) ?? throw new RepaymentRefused('deduction_not_answered');

            if ($answer->deducted === $deducted) {
                return $answer;
            }

            // First, so the instalments are worked out without it.
            $answer->corrected_by = $accountsUser->id;
            $answer->corrected_at = now()->toImmutable();
            $answer->save();

            if ($answer->deducted) {
                $this->reverse->handle(Repayment::query()->findOrFail($answer->repayment_id), $accountsUser, $reason, correctsDeduction: true);
                EmployerBalance::reverseDeduction($answer, $accountsUser->id);
            }

            // Reversing may have opened the advance again.
            $advance = Advance::query()->withoutGlobalScopes()->findOrFail($line->advance_id);

            return $this->answers->record($advance, $line, $accountsUser->id, $deducted, $reason, tellBorrower: false);
        });
    }
}
