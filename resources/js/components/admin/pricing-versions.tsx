import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { StatusBadge } from '@/components/status-badge';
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
};

const cell = 'border-b border-border px-4 py-3 text-left align-top';

// Pricing versions, newest first (PHASES.md P1-X3). Every figure arrives formatted by the
// server. This page never works out a rate or amount itself.
export function PricingVersionsTable({ versions }: { versions: PricingVersion[] }) {
    if (versions.length === 0) {
        return <p className="text-body text-ink-muted">{pricingText.noVersions}</p>;
    }

    return (
        <div className="overflow-x-auto rounded-md border border-border">
            <table className="w-full text-body text-ink">
                <thead>
                    <tr>
                        {[
                            pricingText.fromColumn,
                            pricingText.toColumn,
                            pricingText.applicationFeeColumn,
                            pricingText.serviceFeeColumn,
                            pricingText.interestColumn,
                            pricingText.limitColumn,
                            pricingText.minimumColumn,
                        ].map((heading) => (
                            <th key={heading} scope="col" className={`${cell} font-semibold`}>
                                {heading}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {versions.map((version) => (
                        <tr key={version.id}>
                            <td className={`${cell} tabular-nums`}>
                                <div className="flex flex-col gap-2">
                                    {version.effectiveFrom}
                                    {version.inForce && <StatusBadge tone="success">{pricingText.inForce}</StatusBadge>}
                                </div>
                            </td>
                            <td className={`${cell} tabular-nums`}>{version.effectiveTo ?? pricingText.openEnded}</td>
                            <td className={`${cell} text-right tabular-nums`}>{version.applicationFee}</td>
                            <td className={`${cell} text-right tabular-nums`}>{version.serviceFee}</td>
                            <td className={`${cell} text-right tabular-nums`}>{version.interest}</td>
                            <td className={`${cell} text-right tabular-nums`}>{version.limitShare}</td>
                            <td className={`${cell} text-right tabular-nums`}>{version.minAmount}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function PricingVersionForm({ action, today }: { action: string; today: string }) {
    const form = useForm({
        application_fee_percent: '',
        service_fee_percent: '',
        interest_percent: '',
        limit_share_percent: '',
        min_amount: '',
        effective_from: today,
    });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(action, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
            },
        });
    }

    const field = (name: keyof typeof form.data, label: string, type: 'text' | 'date' = 'text') => (
        <TextField
            id={`pricing-${name}`}
            name={name}
            type={type}
            label={label}
            value={form.data[name]}
            onChange={(value) => {
                form.setData(name, value);
            }}
            error={form.errors[name]}
            inputMode={type === 'text' ? 'decimal' : undefined}
            autoComplete="off"
        />
    );

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            <h3 className="text-card-heading text-ink">{pricingText.addHeading}</h3>
            <div className="grid gap-6 md:grid-cols-2">
                {field('application_fee_percent', pricingText.applicationFeeLabel)}
                {field('service_fee_percent', pricingText.serviceFeeLabel)}
                {field('interest_percent', pricingText.interestLabel)}
                {field('limit_share_percent', pricingText.limitLabel)}
                {field('min_amount', pricingText.minimumLabel)}
                {field('effective_from', pricingText.fromLabel, 'date')}
            </div>
            <SubmitButton processing={form.processing}>{pricingText.addButton}</SubmitButton>
        </form>
    );
}
