import type { BadgeTone } from '@/components/status-badge';

export type KycStatus = 'not_submitted' | 'submitted' | 'approved' | 'rejected';
export type DocumentType = 'nrc' | 'payslip' | 'bank_statement' | 'proof_of_residence';
export type ReviewStatus = 'pending' | 'accepted' | 'rejected';

export const kycStatusTone: Record<KycStatus, BadgeTone> = {
    not_submitted: 'neutral',
    submitted: 'info',
    approved: 'success',
    rejected: 'danger',
};

export const reviewStatusTone: Record<ReviewStatus, BadgeTone> = {
    pending: 'neutral',
    accepted: 'success',
    rejected: 'danger',
};

export type AccountStatus = 'pending_employer' | 'pending_lender' | 'active' | 'rejected' | 'suspended' | 'left';

export const accountStatusTone: Record<AccountStatus, BadgeTone> = {
    pending_employer: 'neutral',
    pending_lender: 'info',
    active: 'success',
    rejected: 'danger',
    suspended: 'danger',
    left: 'neutral',
};
