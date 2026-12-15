import { pricingText } from '@/content/admin';

export type PricingVersion = {
    id: number;
    applicationFee: string;
    serviceFee: string;
    interest: string;
    limitShare: string;
    minAmount: string;
    effectiveFrom: string;
    effectiveTo: string | null;
    inForce: boolean;
    scheduled: boolean;
};

export const rates = [
    { key: 'applicationFee', field: 'application_fee_percent', label: pricingText.applicationFeeColumn },
    { key: 'serviceFee', field: 'service_fee_percent', label: pricingText.serviceFeeColumn },
    { key: 'interest', field: 'interest_percent', label: pricingText.interestColumn },
    { key: 'limitShare', field: 'limit_share_percent', label: pricingText.limitColumn },
    { key: 'minAmount', field: 'min_amount', label: pricingText.minimumColumn },
] as const;
