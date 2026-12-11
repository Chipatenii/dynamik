<?php

declare(strict_types=1);

namespace App\Domain\Decisioning\Enums;

/**
 * The automatic rules in SYSTEM_DESIGN.md section 6.3, in the order they run. All must
 * pass for the offer to go out without a loan officer.
 */
enum AdvanceRule: string
{
    case Account = 'account';
    case Employer = 'employer';
    case Limit = 'limit';
    case Arrears = 'arrears';
    case Contract = 'contract';
    case Probation = 'probation';
    case Tenure = 'tenure';
    case PayoutAccount = 'payout_account';
}
