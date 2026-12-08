<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Actions;

use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Domain\Payouts\Support\NameMatch;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts type in the name the mobile money number is registered to, and the system
 * compares it with the borrower's name (Innocent, 8 December 2026). Checked once: a
 * changed number is a new account to check.
 */
final readonly class VerifyPayoutAccount
{
    /**
     * @throws AuthorizationException
     * @throws PayoutRefused
     */
    public function handle(PayoutAccount $account, User $accountsUser, string $registeredName): PayoutAccount
    {
        if (! $accountsUser->can(StaffPermission::RecordPayouts->value)) {
            throw new AuthorizationException('Only Accounts can check a payout account.');
        }

        return DB::transaction(function () use ($account, $accountsUser, $registeredName): PayoutAccount {
            $locked = PayoutAccount::query()->with('borrower.user')->lockForUpdate()->findOrFail($account->id);

            if ($locked->replaced_at !== null || $locked->verified_at !== null) {
                throw new PayoutRefused('payout_account_not_waiting');
            }

            $locked->registered_name = $registeredName;
            $locked->name_matches = NameMatch::matches($locked->borrower->user->name, $registeredName);
            $locked->verified_by = $accountsUser->id;
            $locked->verified_at = now()->toImmutable();
            $locked->save();

            return $locked;
        });
    }
}
