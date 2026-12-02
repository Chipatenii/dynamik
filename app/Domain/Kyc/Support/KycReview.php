<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Support;

use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycStatus;

/**
 * When a loan officer may finish a KYC review. Only after the employer confirmed the employee. Approval needs every file reviewed and
 * enough accepted files of each type. Sending documents back needs every file reviewed
 * and at least one not accepted, so the borrower always sees a reason.
 */
final class KycReview
{
    public static function canApprove(Borrower $borrower): bool
    {
        return self::isOpen($borrower)
            && ! self::hasPending($borrower)
            && DocumentRequirements::isComplete($borrower);
    }

    public static function canReject(Borrower $borrower): bool
    {
        return self::isOpen($borrower)
            && ! self::hasPending($borrower)
            && $borrower->kycDocuments()->where('review_status', DocumentReviewStatus::Rejected->value)->exists();
    }

    /**
     * Documents are reviewed once submitted and after the employer confirmed the employee
     * (SYSTEM_DESIGN.md section 6.1).
     */
    public static function isOpen(Borrower $borrower): bool
    {
        return $borrower->kyc_status === KycStatus::Submitted && $borrower->account_status === AccountStatus::PendingLender;
    }

    private static function hasPending(Borrower $borrower): bool
    {
        return $borrower->kycDocuments()->where('review_status', DocumentReviewStatus::Pending->value)->exists();
    }
}
