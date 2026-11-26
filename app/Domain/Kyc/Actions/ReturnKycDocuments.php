<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Actions;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Exceptions\KycReviewRefused;
use App\Domain\Kyc\Support\KycReview;
use Illuminate\Support\Facades\DB;

/**
 * Sends KYC back to the borrower to replace the files that were not accepted (PHASES.md P1-08). The borrower sees each file's reason on their documents page. The activity log records who decided.
 */
final class ReturnKycDocuments
{
    /**
     * @throws KycReviewRefused
     */
    public function handle(Borrower $borrower): void
    {
        DB::transaction(function () use ($borrower): void {
            $borrower = Borrower::query()->lockForUpdate()->findOrFail($borrower->id);

            if (! KycReview::canReject($borrower)) {
                throw new KycReviewRefused('This KYC review cannot be finished yet.');
            }

            $borrower->kyc_status = KycStatus::Rejected;
            $borrower->save();
        });
    }
}
