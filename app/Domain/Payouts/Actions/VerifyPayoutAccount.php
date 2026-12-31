<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\Payout;
use App\Domain\Payouts\Models\PayoutAccount;
use App\Domain\Payouts\Support\NameMatch;
use App\Support\Text;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Accounts type in the name the mobile money number is registered to, and the system
 * compares it with the borrower's name (Innocent, 8 December 2026). Checked once: a
 * changed number is a new account to check.
 *
 * It is done when the payout is about to be sent (Innocent, 31 December 2026). A number in
 * another name stops every payout waiting on it at once, so the money is never sent to it, and the borrower
 * is asked for another number.
 */
final readonly class VerifyPayoutAccount
{
    public function __construct(private FailPayout $fail) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws PayoutRefused
     */
    public function handle(PayoutAccount $account, User $accountsUser, string $registeredName): PayoutAccount
    {
        if (! $accountsUser->can(StaffPermission::RecordPayouts->value)) {
            throw new AuthorizationException('Only Accounts can check a payout account.');
        }

        return DB::transaction(function () use ($account, $accountsUser, $registeredName): PayoutAccount {
            // More than one advance can be waiting on the same number. They are locked before
            // the number, the same order as "Get paid".
            $advances = Advance::query()->withoutGlobalScopes()
                ->whereIn('id', Payout::query()->where('payout_account_id', $account->id)->where('status', PayoutStatus::Requested->value)->select('advance_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $locked = PayoutAccount::query()->with('borrower.user')->lockForUpdate()->findOrFail($account->id);

            if ($locked->replaced_at !== null || $locked->verified_at !== null) {
                throw new PayoutRefused('payout_account_not_waiting');
            }

            $locked->registered_name = $registeredName;
            $locked->name_matches = NameMatch::matches($locked->borrower->user->name, $registeredName);
            $locked->verified_by = $accountsUser->id;
            $locked->verified_at = now()->toImmutable();
            $locked->save();

            if (! $locked->name_matches) {
                foreach ($advances->where('status', AdvanceStatus::PayingOut) as $advance) {
                    $this->fail->handle($advance, $accountsUser, Text::get('admin.payout_name_different'));
                }
            }

            return $locked;
        });
    }
}
