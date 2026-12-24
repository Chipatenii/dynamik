<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

enum RepaymentRequestStatus: string
{
    case Open = 'open';
    // The borrower chose something else afterwards.
    case Replaced = 'replaced';
    // Accounts recorded a repayment.
    case Recorded = 'recorded';
}
