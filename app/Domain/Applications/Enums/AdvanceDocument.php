<?php

declare(strict_types=1);

namespace App\Domain\Applications\Enums;

/**
 * The files uploaded with an application (SYSTEM_DESIGN.md sections 4 and 6.8). Each value is
 * the prefix of its columns on affordability_assessments.
 */
enum AdvanceDocument: string
{
    case Payslip = 'payslip';
    case PreApprovalForm = 'pre_approval_form';
}
