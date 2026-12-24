<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;
use App\Support\LusakaTime;

/**
 * An admin pauses an active account, with a reason the borrower sees (SYSTEM_DESIGN.md
 * section 6.1).
 */
final readonly class SuspendAccount
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     */
    public function handle(Borrower $borrower, string $reason): void
    {
        $moved = AccountTransitions::move($borrower, AccountStatus::Suspended, function (Borrower $locked) use ($reason): void {
            $locked->account_status_reason = $reason;
            $locked->borrowing_stopped_on = LusakaTime::today();
        });

        $this->notifier->moved($moved, AccountStatus::Suspended);
    }
}
