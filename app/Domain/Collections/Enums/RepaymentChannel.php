<?php

declare(strict_types=1);

namespace App\Domain\Collections\Enums;

/**
 * How a repayment reached Dynamik (SYSTEM_DESIGN.md section 6.2). Employer deductions come
 * with DYN-CR-003.
 */
enum RepaymentChannel: string
{
    case MobileMoney = 'mobile_money';
    case BankTransfer = 'bank_transfer';
}
