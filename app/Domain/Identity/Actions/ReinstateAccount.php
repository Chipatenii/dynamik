<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;

/**
 * An admin reinstates a suspended account (SYSTEM_DESIGN.md section 6.1).
 */
final readonly class ReinstateAccount
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     */
    public function handle(Borrower $borrower): void
    {
        $moved = AccountTransitions::move($borrower, AccountStatus::Active, function (Borrower $locked): void {
            $locked->account_status_reason = null;
            $locked->borrowing_stopped_on = null;
        }, from: AccountStatus::Suspended);

        $this->notifier->moved($moved, AccountStatus::Active);
    }
}
