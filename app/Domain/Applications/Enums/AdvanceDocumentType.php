<?php

declare(strict_types=1);

namespace App\Domain\Applications\Enums;

/**
 * The documents an employer can ask its employees for with every application
 * (SYSTEM_DESIGN.md section 6.8).
 */
enum AdvanceDocumentType: string
{
    case Payslip = 'payslip';
    case BankStatement = 'bank_statement';
    // Or an employment confirmation letter, as the employer gives one or the other (client, 21 Dec 2026).
    case PreApprovalForm = 'pre_approval_form';

    // What a downloaded file is called, before its number.
    public function fileName(): string
    {
        return match ($this) {
            self::Payslip => 'payslip',
            self::BankStatement => 'bank-statement',
            self::PreApprovalForm => 'letter-or-form',
        };
    }
}
