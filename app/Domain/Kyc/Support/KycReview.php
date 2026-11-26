<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Support;

use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycStatus;

/**
 * When a loan officer may finish a KYC review. Approval needs every file reviewed and
 * enough accepted files of each type. Sending documents back needs every file reviewed
 * and at least one not accepted, so the borrower always sees a reason.
 */
final class KycReview
{
    public static function canApprove(Borrower $borrower): bool
    {
        return $borrower->kyc_status === KycStatus::Submitted
            && ! self::hasPending($borrower)
            && DocumentRequirements::isComplete($borrower);
    }

    public static function canReject(Borrower $borrower): bool
    {
        return $borrower->kyc_status === KycStatus::Submitted
            && ! self::hasPending($borrower)
            && $borrower->kycDocuments()->where('review_status', DocumentReviewStatus::Rejected->value)->exists();
    }

    private static function hasPending(Borrower $borrower): bool
    {
        return $borrower->kycDocuments()->where('review_status', DocumentReviewStatus::Pending->value)->exists();
    }
}
