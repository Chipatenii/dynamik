<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Employers\Support\CurrentEmployer;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Exceptions\AccountTransitionRefused;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Identity\Support\AccountTransitions;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The employer confirms the borrower works for them (SYSTEM_DESIGN.md section 6.1,
 * PHASES.md P1-C1). Dynamik staff then check the documents.
 */
final readonly class ConfirmEmployee
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws AccountTransitionRefused
     * @throws AuthorizationException
     */
    public function handle(Borrower $borrower, User $employerUser): void
    {
        self::assertOwnEmployee($borrower);

        $moved = AccountTransitions::move($borrower, AccountStatus::PendingLender, function (Borrower $locked) use ($employerUser): void {
            $locked->employer_confirmed_by = $employerUser->id;
            $locked->employer_confirmed_at = now();
        }, from: AccountStatus::PendingEmployer);

        $this->notifier->moved($moved, AccountStatus::PendingLender);
    }

    /**
     * Checked here as well as by the employer scope, so the rule holds whoever calls the action.
     */
    public static function assertOwnEmployee(Borrower $borrower): void
    {
        $employerId = CurrentEmployer::id();

        if ($employerId === null || $borrower->employer_id !== $employerId) {
            throw new AuthorizationException('Employer users can only act on their own employees.');
        }
    }
}
