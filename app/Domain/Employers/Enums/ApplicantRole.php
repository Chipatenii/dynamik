<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * Which of the two contacts, HR or payroll, the applicant is (Innocent, 12 December 2026).
 * When the employer is set up (PHASES.md P1-D5), both contacts become portal users and
 * employer_users.role records which contact each one is.
 */
enum ApplicantRole: string
{
    case Hr = 'hr';
    case Payroll = 'payroll';
}
