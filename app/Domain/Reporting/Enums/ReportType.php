<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

/**
 * The staff reports (PHASES.md P2-14, SYSTEM_DESIGN.md section 6.10).
 */
enum ReportType: string
{
    case Disbursements = 'disbursements';
    case Collections = 'collections';
    case Arrears = 'arrears';
    case Employers = 'employers';
}
