<?php

declare(strict_types=1);

namespace App\Domain\Employers\Actions;

use App\Domain\Employers\Exceptions\ApplicationReviewRefused;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Employers\Models\EmployerDocument;
use App\Domain\Employers\Support\ApplicationReview;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * An approver accepts or does not accept one company document (P1-D4), the same way as
 * borrower KYC: a file that is not accepted carries the reason the applicant will see.
 * Files are reviewed only while the application is with Dynamik.
 */
final class ReviewEmployerDocument
{
    /**
     * @throws ApplicationReviewRefused
     */
    public function handle(EmployerDocument $document, User $reviewer, DocumentReviewStatus $decision, ?string $reason): void
    {
        if ($decision === DocumentReviewStatus::Pending) {
            throw new LogicException('A review decision is accepted or rejected.');
        }

        if ($decision === DocumentReviewStatus::Rejected && ($reason === null || trim($reason) === '')) {
            throw new LogicException('A file that is not accepted needs a reason.');
        }

        DB::transaction(function () use ($document, $reviewer, $decision, $reason): void {
            $application = EmployerApplication::query()->lockForUpdate()->findOrFail($document->employer_application_id);
            $document = EmployerDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! ApplicationReview::isOpen($application)) {
                throw new ApplicationReviewRefused('Files are reviewed only while the application is with Dynamik.');
            }

            $document->review_status = $decision;
            $document->rejection_reason = $decision === DocumentReviewStatus::Rejected ? trim((string) $reason) : null;
            $document->reviewed_by = $reviewer->id;
            $document->reviewed_at = now()->toImmutable();
            $document->save();
        });
    }
}
