<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Enums;

// Each document's review by staff (SYSTEM_DESIGN.md section 4). Staff review comes in P1-08.
enum DocumentReviewStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
}
