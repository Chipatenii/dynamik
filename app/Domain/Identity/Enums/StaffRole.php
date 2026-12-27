<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

/**
 * The four staff roles (SYSTEM_DESIGN.md section 8, SECURITY.md item 5), least privilege:
 * an Admin manages staff and views everything, a Loan officer reviews KYC and decides
 * advances that fail a rule, Accounts check payout accounts and record payouts and repayments, and Viewer
 * only sees the reports.
 */
enum StaffRole: string
{
    case Admin = 'admin';
    case LoanOfficer = 'loan_officer';
    case Accounts = 'accounts';
    case Viewer = 'viewer';

    /**
     * Must match the roles migrations. A test checks the database against this list.
     *
     * @return list<StaffPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => [StaffPermission::ManageStaff, StaffPermission::ViewBorrowers, StaffPermission::ViewActivityLog, StaffPermission::ManageEmployers, StaffPermission::ManagePricing, StaffPermission::SuspendAccounts, StaffPermission::ViewAdvances, StaffPermission::ViewReports],
            self::LoanOfficer => [StaffPermission::ViewBorrowers, StaffPermission::ReviewKyc, StaffPermission::ViewAdvances, StaffPermission::ReviewAdvances],
            self::Accounts => [StaffPermission::ViewAdvances, StaffPermission::RecordPayouts, StaffPermission::RecordRepayments, StaffPermission::ViewReports],
            self::Viewer => [StaffPermission::ViewReports],
        };
    }
}
