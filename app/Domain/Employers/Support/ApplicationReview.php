<?php

declare(strict_types=1);

namespace App\Domain\Employers\Support;

use App\Domain\Employers\Enums\ApplicationStatus;
use App\Domain\Employers\Models\EmployerApplication;
use App\Domain\Kyc\Enums\DocumentReviewStatus;

/**
 * When an approver may decide (SYSTEM_DESIGN.md section 6.6, P1-D4). Only a submitted
 * application is reviewed; approving also needs every file looked at and the compulsory
 * answers and documents complete.
 */
final class ApplicationReview
{
    public static function isOpen(EmployerApplication $application): bool
    {
        return $application->status === ApplicationStatus::Submitted;
    }

    public static function hasPending(EmployerApplication $application): bool
    {
        return $application->documents()->where('review_status', DocumentReviewStatus::Pending->value)->exists();
    }

    /**
     * Rejected files are not counted, so what is left is all accepted.
     */
    public static function canApprove(EmployerApplication $application): bool
    {
        return self::isOpen($application)
            && ! self::hasPending($application)
            && ApplicationRequirements::isComplete($application);
    }
}
