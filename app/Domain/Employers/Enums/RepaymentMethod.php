<?php

declare(strict_types=1);

namespace App\Domain\Employers\Enums;

// Set per employer (CLAUDE.md section 7).
enum RepaymentMethod: string
{
    case PayrollDeduction = 'payroll_deduction';
    case DirectSettlement = 'direct_settlement';
}
