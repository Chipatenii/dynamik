<?php

declare(strict_types=1);

namespace App\Domain\Decisioning\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BorrowerStanding;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A loan officer declines an advance that failed a rule, with a reason (SYSTEM_DESIGN.md
 * section 6.2), or closes one before payout when the borrower was suspended or left. Declining in Employer review is the employer's (DeclineAsEmployer).
 */
final readonly class DeclineAdvance
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Advance $advance, User $officer, string $reason): Advance
    {
        if (! $officer->can(StaffPermission::ReviewAdvances->value)) {
            throw new AuthorizationException('Only a loan officer can decline an advance.');
        }

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Declined, $officer->id, $reason, static function (Advance $locked) use ($reason): void {
            // After the borrower accepted, only a stopped account ends it.
            if ($locked->status !== AdvanceStatus::OfficerReview && BorrowerStanding::mayBorrow($locked->borrower_id)) {
                throw new AdvanceTransitionRefused('Only an advance for a suspended or left borrower can be closed now.');
            }

            $locked->status_reason = $reason;
        }, from: [AdvanceStatus::OfficerReview, AdvanceStatus::Accepted, AdvanceStatus::PayoutFailed]);

        $this->notifier->moved($moved, AdvanceStatus::Declined);

        return $moved;
    }
}
