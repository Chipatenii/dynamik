<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

/**
 * What a staff member may do (SECURITY.md item 5). The advance permissions came with
 * PHASES.md P1-C6. P2-10 added recording repayments.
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
    case ViewAdvances = 'view advances';
    // Approving and paying out are separate, so one person can't do both (SYSTEM_DESIGN.md section 8).
    case ReviewAdvances = 'review advances';
    case RecordPayouts = 'record payouts';
    case RecordRepayments = 'record repayments';
    // PHASES.md P2-14.
    case ViewReports = 'view reports';
    // Given to a staff member by an admin, not by a role: the CEO and the COO approve
    // employer applications (SYSTEM_DESIGN.md section 6.6, DYN-CR-002).
    case ApproveEmployers = 'approve employers';
}
