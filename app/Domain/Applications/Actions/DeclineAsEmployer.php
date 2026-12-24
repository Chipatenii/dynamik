<?php

declare(strict_types=1);

namespace App\Domain\Applications\Actions;

use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The employer declines an advance, with a reason the borrower sees (PHASES.md P2-X1,
 * SYSTEM_DESIGN.md section 6.2).
 */
final readonly class DeclineAsEmployer
{
    public function __construct(private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Advance $advance, User $employerUser, string $reason): Advance
    {
        if (! $employerUser->can('reviewAsEmployer', $advance)) {
            throw new AuthorizationException('Only the borrower\'s employer can decline this advance.');
        }

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Declined, $employerUser->id, $reason, static function (Advance $locked) use ($reason): void {
            $locked->status_reason = $reason;
        }, from: [AdvanceStatus::EmployerReview]);

        $this->notifier->moved($moved, AdvanceStatus::Declined);

        return $moved;
    }
}
