<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * What a borrower asks to pay on "Repay loan" (SYSTEM_DESIGN.md section 4).
 */
enum RepaymentRequestType: string
{
    case Full = 'full';
    case Part = 'part';
    case InterestOnly = 'interest_only';
}
