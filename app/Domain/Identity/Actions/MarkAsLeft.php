<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;
use App\Support\LusakaTime;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The employer or a Dynamik admin says a borrower no longer works for the employer, with a
 * reason (SYSTEM_DESIGN.md section 6.1, PHASES.md P2-17). They cannot borrow any more, but can
 * still log in and repay.
 */
final readonly class MarkAsLeft
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Borrower $borrower, User $user, string $reason): void
    {
        $allowed = $user->type === UserType::Employer
            ? $user->is_active && EmployerUser::query()->where('user_id', $user->id)->where('employer_id', $borrower->employer_id)->exists()
            : $user->type === UserType::Staff && $user->can(StaffPermission::SuspendAccounts->value);

        if (! $allowed) {
            throw new AuthorizationException('Only the borrower\'s employer or a Dynamik admin can mark them as left.');
        }

        $moved = AccountTransitions::move($borrower, AccountStatus::Left, static function (Borrower $locked) use ($reason): void {
            $locked->account_status_reason = $reason;
            $locked->borrowing_stopped_on = LusakaTime::today();
        });

        $this->notifier->moved($moved, AccountStatus::Left);
    }
}
