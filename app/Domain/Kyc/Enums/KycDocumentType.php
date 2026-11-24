<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Enums;

// The documents captured at registration (PHASES.md P1-06).
enum KycDocumentType: string
{
    case Nrc = 'nrc';
    case Payslip = 'payslip';
    case BankStatement = 'bank_statement';
    case ProofOfResidence = 'proof_of_residence';
}
