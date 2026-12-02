<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;

/**
 * A loan officer rejects an account after the employer confirmed it, with a reason
 * (SYSTEM_DESIGN.md section 6.1). For documents that only need replacing, the officer
 * sends them back instead (ReturnKycDocuments).
 */
final readonly class RejectAccount
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     */
    public function handle(Borrower $borrower, User $officer, string $reason): void
    {
        $moved = AccountTransitions::move($borrower, AccountStatus::Rejected, function (Borrower $locked) use ($officer, $reason): void {
            $locked->account_status_reason = $reason;
            $locked->lender_confirmed_by = $officer->id;
            $locked->lender_confirmed_at = now();
        }, from: AccountStatus::PendingLender);

        $this->notifier->moved($moved, AccountStatus::Rejected);
    }
}
