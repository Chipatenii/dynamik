import type { BadgeTone } from '@/components/status-badge';

// SYSTEM_DESIGN.md section 6.2.
export type AdvanceStatus =
    | 'employer_review'
    | 'auto_check'
    | 'officer_review'
    | 'offered'
    | 'accepted'
    | 'withdrawn'
    | 'expired'
    | 'declined'
    | 'paying_out'
    | 'payout_failed'
    | 'active'
    | 'overdue'
    | 'repaid';

// Each status has its own words as well, so the badge never relies on colour alone.
export const advanceStatusTone: Record<AdvanceStatus, BadgeTone> = {
    employer_review: 'info',
    auto_check: 'info',
    officer_review: 'info',
    offered: 'info',
    accepted: 'info',
    withdrawn: 'neutral',
    expired: 'neutral',
    declined: 'danger',
    paying_out: 'info',
    payout_failed: 'danger',
    active: 'success',
    overdue: 'danger',
    repaid: 'success',
};

export type AdvanceSummary = {
    id: number;
    status: AdvanceStatus;
    payroll: boolean;
    amount: string;
    months: number | null;
    repaymentDate: string | null;
    appliedOn: string;
};

export type AdvanceFigures = {
    amount: string;
    applicationFee: string | null;
    youReceive: string | null;
    charges: string | null;
    monthlyRepayment: string | null;
    totalRepayment: string | null;
    firstRepaymentDate: string | null;
    finalRepaymentDate: string | null;
    payroll: boolean;
    months: number | null;
    payoutDate: string | null;
    expiresAt?: string;
    acceptedAt?: string | null;
};

export type InstalmentRow = {
    number: number;
    dueDate: string | null;
    amount: string | null;
    paid: string | null;
    status: 'due' | 'paid' | 'settled';
};

export type PayoutAccountState = 'waiting' | 'matches' | 'different';
