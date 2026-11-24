<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Enums;

/**
 * A borrower's KYC status, confirmed by Innocent on 24 November 2026. Uploading every
 * required document submits KYC. Staff approve or reject it in P1-08, and replacing
 * the rejected documents submits it again.
 */
enum KycStatus: string
{
    case NotSubmitted = 'not_submitted';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';

    // Documents can change before submission and after a rejection, never during review.
    public function allowsChanges(): bool
    {
        return $this === self::NotSubmitted || $this === self::Rejected;
    }
}
