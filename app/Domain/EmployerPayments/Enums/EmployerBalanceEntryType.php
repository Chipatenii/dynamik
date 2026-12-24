<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Enums;

/**
 * What changes an employer's balance (SYSTEM_DESIGN.md sections 4 and 6.7). A positive amount
 * adds to what the employer owes Dynamik.
 */
enum EmployerBalanceEntryType: string
{
    case DeductionConfirmed = 'deduction_confirmed';
    case RemittanceReceived = 'remittance_received';
    case Reversal = 'reversal';
}
