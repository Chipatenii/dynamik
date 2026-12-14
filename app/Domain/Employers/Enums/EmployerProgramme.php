<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * The programme an employer prefers (SYSTEM_DESIGN.md section 6.6). A preference only.
 */
enum EmployerProgramme: string
{
    case OneMonth = 'one_month';
    case SeveralMonths = 'several_months';
}
