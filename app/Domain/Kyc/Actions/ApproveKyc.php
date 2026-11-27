<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Actions;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Exceptions\KycReviewRefused;
use App\Domain\Kyc\Support\KycReview;
use Illuminate\Support\Facades\DB;

/**
 * Approves a borrower's KYC once every file is reviewed and enough are accepted (PHASES.md P1-08). The activity log records who decided.
 */
final class ApproveKyc
{
    /**
     * @throws KycReviewRefused
     */
    public function handle(Borrower $borrower): void
    {
        DB::transaction(function () use ($borrower): void {
            $borrower = Borrower::query()->lockForUpdate()->findOrFail($borrower->id);

            if (! KycReview::canApprove($borrower)) {
                throw new KycReviewRefused('This KYC review cannot be finished yet.');
            }

            $borrower->kyc_status = KycStatus::Approved;
            $borrower->save();
        });
    }
}
