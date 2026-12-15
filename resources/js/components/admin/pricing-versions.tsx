import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { ResponsiveTable } from '@/components/responsive-table';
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
    scheduled: boolean;
};

const rates = [
    { key: 'applicationFee', label: pricingText.applicationFeeColumn },
    { key: 'serviceFee', label: pricingText.serviceFeeColumn },
    { key: 'interest', label: pricingText.interestColumn },
    { key: 'limitShare', label: pricingText.limitColumn },
    { key: 'minAmount', label: pricingText.minimumColumn },
] as const;

function PricingTable({ versions }: { versions: PricingVersion[] }) {
    return (
        <ResponsiveTable
            rows={versions}
            rowKey={(version) => version.id}
            columns={[
                { heading: pricingText.fromColumn, format: 'date', render: (version) => version.effectiveFrom },
                {
                    heading: pricingText.toColumn,
                    format: 'date',
                    render: (version) => version.effectiveTo ?? pricingText.openEnded,
                },
                ...rates.map(({ key, label }) => ({
                    heading: key === 'limitShare' ? pricingText.limitHeading : label,
                    format: 'number' as const,
                    render: (version: PricingVersion) => version[key],
                })),
            ]}
        />
    );
}

function CurrentPricing({ version, inherited }: { version: PricingVersion; inherited: boolean }) {
    return (
        <section
            aria-labelledby="current-pricing"
            className="@container rounded-lg border border-border bg-white p-4 md:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-section-heading" id="current-pricing">
                    {inherited ? pricingText.defaultHeading : pricingText.currentHeading}
                </h2>
                <StatusBadge tone="success">{pricingText.inForce}</StatusBadge>
            </div>
            <dl className="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-caption text-ink-muted">
                <div className="flex gap-2">
                    <dt>{pricingText.fromColumn}</dt>
                    <dd className="whitespace-nowrap tabular-nums">{version.effectiveFrom}</dd>
                </div>
                {version.effectiveTo && (
                    <div className="flex gap-2">
                        <dt>{pricingText.toColumn}</dt>
                        <dd className="whitespace-nowrap tabular-nums">{version.effectiveTo}</dd>
                    </div>
                )}
            </dl>
            <dl className="mt-4 grid divide-y divide-border border-t border-border @2xl:grid-cols-3 @2xl:gap-6 @2xl:divide-none @2xl:pt-6 @5xl:grid-cols-5">
                {rates.map(({ key, label }) => (
                    <div
                        key={key}
                        className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-3 last:pb-0 @2xl:block @2xl:py-0"
                    >
                        <dt className="text-body text-ink-muted">{label}</dt>
                        <dd className="text-body font-bold wrap-normal text-ink tabular-nums @2xl:mt-1 @2xl:text-section-heading">
                            {version[key]}
                            {key === 'limitShare' && (
                                <span className="text-caption font-normal text-ink-muted">
                                    {' '}
                                    {pricingText.limitUnit}
                                </span>
                            )}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

type PricingProps = {
    versions: PricingVersion[];
    defaultPricing?: PricingVersion | null;
    action: string | null;
    today: string;
};

export function PricingVersions({ versions, defaultPricing, action, today }: PricingProps) {
    const current = versions.find((version) => version.inForce) ?? defaultPricing;
    // The server sends newest first. Show the next change first and keep history newest first.
    const scheduled = versions.filter((version) => version.scheduled).reverse();
    const history = versions.filter((version) => !version.inForce && !version.scheduled);
    return (
        <div className="space-y-6">
            {current ? (
                <CurrentPricing version={current} inherited={current === defaultPricing} />
            ) : (
                <p className="text-body text-ink-muted">{pricingText.noVersions}</p>
            )}
            {scheduled.length > 0 && (
                <section className="space-y-3" aria-labelledby="scheduled-pricing">
                    <h2 id="scheduled-pricing" className="text-card-heading">
                        {pricingText.scheduledHeading}
                    </h2>
                    <PricingTable versions={scheduled} />
                </section>
            )}
            {action && <PricingVersionForm action={action} today={today} />}
            {history.length > 0 && (
                <details className="space-y-3">
                    <summary className="min-h-11 cursor-pointer py-3 text-card-heading text-emerald-dark focus-visible:outline-2 focus-visible:outline-emerald">
                        {pricingText.versionsHeading} ({history.length})
                    </summary>
                    <PricingTable versions={history} />
                </details>
            )}
        </div>
    );
}

function PricingVersionForm({ action, today }: { action: string; today: string }) {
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
        <form onSubmit={submit} noValidate className="space-y-6 rounded-lg border border-border bg-white p-4 md:p-6">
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
