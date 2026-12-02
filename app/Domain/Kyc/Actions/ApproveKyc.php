<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Actions;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\AccountNotifier;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Exceptions\KycReviewRefused;
use App\Domain\Kyc\Support\KycReview;
use Illuminate\Support\Facades\DB;

/**
 * A loan officer approves the documents, which makes the account Active
 * (SYSTEM_DESIGN.md section 6.1, PHASES.md P1-08 and P1-C1). Allowed only once the
 * employer has confirmed the employee, every file is reviewed and enough are accepted.
 */
final readonly class ApproveKyc
{
    public function __construct(private AccountNotifier $notifier) {}

    /**
     * @throws KycReviewRefused
     */
    public function handle(Borrower $borrower, User $officer): void
    {
        $approved = DB::transaction(function () use ($borrower, $officer): Borrower {
            $borrower = Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($borrower->id);

            if (! KycReview::canApprove($borrower) || ! $borrower->account_status->canMoveTo(AccountStatus::Active)) {
                throw new KycReviewRefused('This KYC review cannot be finished yet.');
            }

            $borrower->kyc_status = KycStatus::Approved;
            $borrower->account_status = AccountStatus::Active;
            $borrower->lender_confirmed_by = $officer->id;
            $borrower->lender_confirmed_at = now();
            $borrower->save();

            return $borrower;
        });

        $this->notifier->moved($approved, AccountStatus::Active);
    }
}
