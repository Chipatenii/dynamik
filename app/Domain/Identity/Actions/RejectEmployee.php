<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The employer says the person is not their employee, with a reason (SYSTEM_DESIGN.md
 * section 6.1). The account is closed.
 */
final readonly class RejectEmployee
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Borrower $borrower, string $reason): void
    {
        ConfirmEmployee::assertOwnEmployee($borrower);

        $moved = AccountTransitions::move($borrower, AccountStatus::Rejected, function (Borrower $locked) use ($reason): void {
            $locked->account_status_reason = $reason;
        }, from: AccountStatus::PendingEmployer);

        $this->notifier->moved($moved, AccountStatus::Rejected, byEmployer: true);
    }
}
