<?php

declare(strict_types=1);

namespace App\Domain\Affordability\Enums;

/**
 * What the employer says about the borrower's contract when reviewing an advance
 * (SYSTEM_DESIGN.md section 6.3). A fixed-term contract always comes with its end date.
 */
enum EmploymentType: string
{
    case Permanent = 'permanent';
    case FixedTerm = 'fixed_term';
}
