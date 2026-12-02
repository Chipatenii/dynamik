<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

/**
 * What a staff member may do in Phase 1 (SECURITY.md item 5). Phase 2 adds the advance,
 * disbursement, repayment and report permissions.
 */
enum StaffPermission: string
{
    case ManageStaff = 'manage staff';
    case ViewBorrowers = 'view borrowers';
    case ReviewKyc = 'review kyc';
    case ViewActivityLog = 'view activity log';
    case ManageEmployers = 'manage employers';
    case ManagePricing = 'manage pricing';
    case SuspendAccounts = 'suspend accounts';
}
