<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * How a repayment was made (SYSTEM_DESIGN.md sections 6.2 and 6.7).
 */
enum RepaymentChannel: string
{
    case MobileMoney = 'mobile_money';
    case BankTransfer = 'bank_transfer';
    // Taken from pay by the employer, who then owes it to Dynamik. Never typed in by Accounts.
    case EmployerDeduction = 'employer_deduction';
}
