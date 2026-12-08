<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Enums;

/**
 * The ledger entry types in SYSTEM_DESIGN.md section 4. A positive amount adds to what the
 * borrower owes and a negative amount takes away from it, so an advance's balance is the
 * plain sum of its entries.
 */
enum LedgerEntryType: string
{
    // The cash sent to the borrower: the amount applied for less the application fee.
    case PrincipalDisbursed = 'principal_disbursed';
    // Kept back from the payout, so the two together are the amount applied for.
    case ApplicationFeeCharged = 'application_fee_charged';
    case ServiceFeeCharged = 'service_fee_charged';
    case InterestCharged = 'interest_charged';
    case PenaltyCharged = 'penalty_charged';
    case RepaymentReceived = 'repayment_received';
    case SettlementAdjustment = 'settlement_adjustment';
    case Waiver = 'waiver';
    case Reversal = 'reversal';
}
