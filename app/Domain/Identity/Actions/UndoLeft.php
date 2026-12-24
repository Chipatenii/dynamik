<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * An admin corrects a borrower marked as left by mistake, with a reason kept in the activity
 * log (Innocent, 24 December 2026).
 */
final readonly class UndoLeft
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Borrower $borrower, User $admin, string $reason): void
    {
        if (! $admin->can(StaffPermission::SuspendAccounts->value)) {
            throw new AuthorizationException('Only an admin can undo this.');
        }

        $moved = AccountTransitions::move($borrower, AccountStatus::Active, static function (Borrower $locked) use ($admin, $reason): void {
            $locked->account_status_reason = null;
            $locked->borrowing_stopped_on = null;
            activity()->performedOn($locked)->causedBy($admin)->event('left_undone')->withProperties(['attributes' => ['reason' => $reason]])->log('left_undone');
        }, from: AccountStatus::Left);

        $this->notifier->moved($moved, AccountStatus::Active);
    }
}
