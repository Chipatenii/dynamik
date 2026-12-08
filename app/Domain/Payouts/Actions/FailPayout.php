<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\Payout;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Accounts could not send the money, with a reason (SYSTEM_DESIGN.md section 6.2). No money
 * moved, so nothing is written to the ledger. The borrower can tap "Get paid" again.
 */
final readonly class FailPayout
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws PayoutRefused
     */
    public function handle(Advance $advance, User $accountsUser, string $reason): Advance
    {
        if (! $accountsUser->can(StaffPermission::RecordPayouts->value)) {
            throw new AuthorizationException('Only Accounts can record a failed payout.');
        }

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::PayoutFailed, $accountsUser->id, $reason, static function (Advance $locked) use ($accountsUser, $reason): void {
            $payout = Payout::query()->where('advance_id', $locked->id)->where('status', PayoutStatus::Requested->value)->lockForUpdate()->first();

            if ($payout === null) {
                throw new PayoutRefused('payout_not_waiting');
            }

            $payout->status = PayoutStatus::Failed;
            $payout->failed_by = $accountsUser->id;
            $payout->failed_at = now()->toImmutable();
            $payout->failure_reason = $reason;
            $payout->save();
        }, from: [AdvanceStatus::PayingOut]);

        $this->notifier->moved($moved, AdvanceStatus::PayoutFailed);

        return $moved;
    }
}
