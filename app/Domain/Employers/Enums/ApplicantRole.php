<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

/**
 * Which of the two contacts the applicant is (Innocent, 12 December 2026). Their account
 * becomes that contact's portal user on approval.
 */
enum ApplicantRole: string
{
    case Hr = 'hr';
    case Payroll = 'payroll';
}
