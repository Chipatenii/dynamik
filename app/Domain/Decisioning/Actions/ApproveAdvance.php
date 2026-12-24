<?php

declare(strict_types=1);

namespace App\Domain\Decisioning\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Models\Employer;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BorrowerStanding;
use App\Domain\Offers\Actions\MakeOffer;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A loan officer approves an advance that failed a rule, and the offer goes to the
 * borrower (SYSTEM_DESIGN.md section 6.2). The officer is recorded, so they cannot also
 * record its payout (CLAUDE.md section 5, rule 6).
 */
final readonly class ApproveAdvance
{
    public function __construct(private MakeOffer $makeOffer, private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Advance $advance, User $officer): Advance
    {
        if (! $officer->can(StaffPermission::ReviewAdvances->value)) {
            throw new AuthorizationException('Only a loan officer can approve an advance.');
        }

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Offered, $officer->id, null, function (Advance $locked) use ($officer): void {
            // Suspended or left since applying (Innocent, 24 December 2026).
            if (! BorrowerStanding::mayBorrow($locked->borrower_id)) {
                throw new AdvanceTransitionRefused('This borrower cannot borrow at the moment.');
            }

            // Only lifting the hold allows new advances again (SYSTEM_DESIGN.md section 6.7).
            if (Employer::query()->whereKey($locked->employer_id)->where('status', EmployerStatus::OnHold->value)->exists()) {
                throw new AdvanceTransitionRefused('This borrower\'s employer is on hold.');
            }

            $locked->approved_by = $officer->id;
            $locked->approved_at = now()->toImmutable();
            $this->makeOffer->onLocked($locked);
        }, from: [AdvanceStatus::OfficerReview]);

        $this->notifier->moved($moved, AdvanceStatus::Offered);

        return $moved;
    }
}
