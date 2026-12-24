<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts correct an employer payment recorded by mistake (PHASES.md P2-E3). Its balance
 * entry is reversed, never edited, so the employer owes the amount again.
 */
final readonly class ReverseRemittance
{
    /**
     * @throws AuthorizationException
     * @throws RemittanceRefused
     */
    public function handle(EmployerRemittance $remittance, User $accountsUser, string $reason): EmployerRemittance
    {
        if (! $accountsUser->can(StaffPermission::RecordRepayments->value)) {
            throw new AuthorizationException('Only Accounts can reverse an employer payment.');
        }

        return DB::transaction(function () use ($remittance, $accountsUser, $reason): EmployerRemittance {
            DeductionSchedule::query()->where('employer_id', $remittance->employer_id)->whereDate('payday', $remittance->payday->toDateString())->lockForUpdate()->sole();
            $locked = EmployerRemittance::query()->lockForUpdate()->findOrFail($remittance->id);

            if ($locked->recorded_at === null) {
                throw new RemittanceRefused('remittance_not_recorded');
            }

            if ($locked->reversed_at !== null) {
                throw new RemittanceRefused('remittance_already_reversed');
            }

            EmployerBalance::reverseReceived($locked, $accountsUser->id);
            $locked->reversed_by = $accountsUser->id;
            $locked->reversed_at = now()->toImmutable();
            $locked->reversal_reason = $reason;
            $locked->save();

            return $locked;
        });
    }
}
