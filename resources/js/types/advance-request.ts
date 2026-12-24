import type { BadgeTone } from '@/components/status-badge';
import { advanceRequestsText } from '@/content/employer';

// An advance as the borrower's employer sees it (PHASES.md P2-X1).
export type AdvanceRequest = {
    id: number;
    name: string;
    employeeNumber: string | null;
    payroll: boolean;
    amount: string;
    months: number | null;
    repaymentDate: string | null;
    appliedOn: string;
    // The employer's own decision, never what Dynamik or the borrower did next.
    outcome: 'waiting' | 'approved' | 'declined';
};

export const outcomeTone: Record<AdvanceRequest['outcome'], BadgeTone> = {
    waiting: 'info',
    approved: 'success',
    declined: 'danger',
};

export function repaymentPeriod(months: number | null): string | null {
    if (months === null) return null;

    return `${String(months)} ${months === 1 ? advanceRequestsText.month : advanceRequestsText.months}`;
}
