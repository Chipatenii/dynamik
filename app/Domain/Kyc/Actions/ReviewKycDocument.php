<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Actions;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Exceptions\KycReviewRefused;
use App\Domain\Kyc\Models\KycDocument;
use App\Domain\Kyc\Support\KycReview;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A loan officer accepts or does not accept one file (PHASES.md P1-08). A file that is
 * not accepted always carries the reason the borrower will see, confirmed by Innocent on
 * 26 November 2026. Files can be reviewed only while KYC is under review.
 */
final class ReviewKycDocument
{
    /**
     * @throws KycReviewRefused
     */
    public function handle(KycDocument $document, User $reviewer, DocumentReviewStatus $decision, ?string $reason): void
    {
        if ($decision === DocumentReviewStatus::Pending) {
            throw new LogicException('A review decision is accepted or rejected.');
        }

        if ($decision === DocumentReviewStatus::Rejected && ($reason === null || trim($reason) === '')) {
            throw new LogicException('A file that is not accepted needs a reason.');
        }

        DB::transaction(function () use ($document, $reviewer, $decision, $reason): void {
            $borrower = Borrower::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($document->borrower_id);
            $document = KycDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! KycReview::isOpen($borrower)) {
                throw new KycReviewRefused('Files can be reviewed only while KYC is under review, after the employer confirmed the employee.');
            }

            $document->review_status = $decision;
            $document->rejection_reason = $decision === DocumentReviewStatus::Rejected ? trim((string) $reason) : null;
            $document->reviewed_by = $reviewer->id;
            $document->reviewed_at = now();
            $document->save();
        });
    }
}
