import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { ReasonForm } from '@/components/admin/reason-form';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';
import { accountsText, advancesText, employersText, payoutsText } from '@/content/admin';
import { kycStatusText } from '@/content/kyc';
import AdminLayout from '@/layouts/admin-layout';
import {
    type AdvanceFigures,
    type AdvanceStatus,
    type AdvanceSummary,
    advanceStatusTone,
    type InstalmentRow,
} from '@/types/advance';

type Props = {
    advance: AdvanceSummary & {
        name: string;
        borrowerId: number;
        employer: string;
        employeeNumber: string | null;
        reason: string | null;
    };
    rules: {
        id: number;
        rule: string;
        passed: boolean;
        checked: { key: string; value: string | boolean | null }[];
        runAt: string;
    }[];
    offer: (AdvanceFigures & { acceptedAt: string | null }) | null;
    figures: AdvanceFigures | null;
    instalments: InstalmentRow[];
    payouts: {
        id: number;
        attempt: number;
        status: 'requested' | 'confirmed' | 'failed';
        amount: string | null;
        reference: string | null;
        paidOn: string | null;
        failureReason: string | null;
    }[];
    ledger: {
        id: number;
        type: keyof typeof advancesText.ledgerType;
        amount: string | null;
        credit: boolean;
        date: string;
    }[];
    events: {
        id: number;
        from: AdvanceStatus | null;
        to: AdvanceStatus;
        who: string | null;
        reason: string | null;
        when: string | null;
    }[];
    canDecide: boolean;
};

const panel = 'rounded-lg border border-border bg-white p-6';
const cell = 'border-b border-border px-4 py-3 text-left align-top';
const payoutTone: Record<Props['payouts'][number]['status'], BadgeTone> = {
    requested: 'info',
    confirmed: 'success',
    failed: 'danger',
};

function Panel({ id, heading, children }: { id: string; heading: string; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className={`${panel} space-y-4`}>
            <h2 id={id} className="text-card-heading text-ink">
                {heading}
            </h2>
            {children}
        </section>
    );
}

function Table({ headings, children }: { headings: string[]; children: ReactNode }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-body text-ink">
                <thead>
                    <tr>
                        {headings.map((heading) => (
                            <th key={heading} scope="col" className={`${cell} font-semibold`}>
                                {heading}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

function figureRows(figures: AdvanceFigures): [string, string | null][] {
    return [
        [advancesText.amount, figures.amount],
        [advancesText.applicationFee, figures.applicationFee],
        [advancesText.youReceive, figures.youReceive],
        [advancesText.charges, figures.charges],
        [advancesText.monthlyRepayment, figures.monthlyRepayment],
        [advancesText.totalRepayment, figures.totalRepayment],
        [advancesText.payoutDate, figures.payoutDate],
        [advancesText.firstRepaymentDate, figures.firstRepaymentDate],
        [advancesText.finalRepaymentDate, figures.finalRepaymentDate],
    ];
}

// Codes stored with a rule result, in the words the portal already uses for them.
const valueWords: Record<string, Record<string, string>> = {
    account_status: accountsText.status,
    kyc_status: kycStatusText.label,
    status: employersText.statuses,
    employment_type: advancesText.employmentType,
    provider: payoutsText.provider,
};

function checkedValue(key: string, value: string | boolean | null) {
    if (typeof value === 'string' && valueWords[key]?.[value] !== undefined) {
        return valueWords[key][value];
    }

    if (value === true) {
        return advancesText.yes;
    }

    if (value === false) {
        return advancesText.no;
    }

    return value ?? advancesText.notKnown;
}

// One advance for staff (PHASES.md P1-C6): rule results, offer, payouts, schedule, ledger and
// history, and a loan officer's decision when a rule failed (SYSTEM_DESIGN.md section 6.3).
export default function AdvanceShow({
    advance,
    rules,
    offer,
    figures,
    instalments,
    payouts,
    ledger,
    events,
    canDecide,
}: Props) {
    const { errors } = usePage().props;
    const approve = useForm({});

    return (
        <AdminLayout title={`${advancesText.heading} ${advance.name}`}>
            <div className="space-y-6">
                <Link
                    href={route('admin.advances.index')}
                    className="inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                    {advancesText.back}
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-page-title wrap-anywhere text-ink">{advance.name}</h1>
                        <p className="text-body text-ink">
                            {advance.employer}
                            {advance.employeeNumber !== null &&
                                `, ${advancesText.employeeNumber} ${advance.employeeNumber}`}
                        </p>
                    </div>
                    <StatusBadge tone={advanceStatusTone[advance.status]}>
                        {advancesText.status[advance.status]}
                    </StatusBadge>
                </div>
                <StatusMessage />
                {errors.decision !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.decision}
                    </p>
                )}
                {advance.reason !== null && (
                    <p className="text-body text-ink">
                        <span className="font-semibold">{advancesText.reason}</span> {advance.reason}
                    </p>
                )}

                {canDecide && (
                    <Panel id="decision-heading" heading={advancesText.decisionHeading}>
                        <p className="text-body text-ink">{advancesText.decisionIntro}</p>
                        <div className="flex flex-wrap items-start gap-3">
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    approve.post(route('admin.advances.approve', advance.id), { preserveScroll: true });
                                }}
                            >
                                <SubmitButton processing={approve.processing}>{advancesText.approve}</SubmitButton>
                            </form>
                            <ReasonForm
                                label={advancesText.decline}
                                fieldLabel={advancesText.declineReasonLabel}
                                cancelLabel={advancesText.cancel}
                                action={route('admin.advances.decline', advance.id)}
                            />
                        </div>
                    </Panel>
                )}

                <div className={`grid items-start gap-6 ${offer === null && figures === null ? '' : 'lg:grid-cols-2'}`}>
                    <Panel id="rules-heading" heading={advancesText.rulesHeading}>
                        {rules.length === 0 ? (
                            <p className="text-body text-ink">{advancesText.rulesEmpty}</p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {rules.map((result) => (
                                    <li key={result.id} className="space-y-2 py-3">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <p className="text-body font-semibold text-ink">
                                                {advancesText.rule[result.rule as keyof typeof advancesText.rule]}
                                            </p>
                                            <StatusBadge tone={result.passed ? 'success' : 'danger'}>
                                                {result.passed ? advancesText.passed : advancesText.failed}
                                            </StatusBadge>
                                        </div>
                                        <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                                            {result.checked.map((row) => (
                                                <div key={row.key}>
                                                    <dt className="text-caption text-ink-muted">
                                                        {advancesText.checked[row.key] ?? row.key}
                                                    </dt>
                                                    <dd className="text-body wrap-anywhere text-ink tabular-nums">
                                                        {checkedValue(row.key, row.value)}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <div className="space-y-6">
                        {offer !== null && (
                            <Panel id="offer-heading" heading={advancesText.offerHeading}>
                                <FigureList
                                    rows={[
                                        ...figureRows(offer),
                                        [advancesText.expiresAt, offer.expiresAt ?? null],
                                        [advancesText.acceptedAt, offer.acceptedAt],
                                    ]}
                                />
                            </Panel>
                        )}
                        {figures !== null && (
                            <Panel id="figures-heading" heading={advancesText.figuresHeading}>
                                <FigureList rows={figureRows(figures)} />
                            </Panel>
                        )}
                    </div>
                </div>

                {payouts.length > 0 && (
                    <Panel id="payouts-heading" heading={advancesText.payoutsHeading}>
                        <Table
                            headings={[
                                advancesText.attemptColumn,
                                advancesText.amountColumn,
                                advancesText.statusColumn,
                                advancesText.referenceColumn,
                                advancesText.paidOnColumn,
                            ]}
                        >
                            {payouts.map((payout) => (
                                <tr key={payout.id}>
                                    <td className={`${cell} tabular-nums`}>{payout.attempt}</td>
                                    <td className={`${cell} tabular-nums`}>{payout.amount}</td>
                                    <td className={cell}>
                                        <StatusBadge tone={payoutTone[payout.status]}>
                                            {advancesText.payoutStatus[payout.status]}
                                        </StatusBadge>
                                        {payout.failureReason !== null && (
                                            <p className="mt-1 text-caption text-ink-muted">{payout.failureReason}</p>
                                        )}
                                    </td>
                                    <td className={`${cell} wrap-anywhere`}>{payout.reference}</td>
                                    <td className={`${cell} tabular-nums`}>{payout.paidOn}</td>
                                </tr>
                            ))}
                        </Table>
                    </Panel>
                )}

                {instalments.length > 0 && (
                    <Panel id="schedule-heading" heading={advancesText.scheduleHeading}>
                        <Table
                            headings={[
                                advancesText.instalmentColumn,
                                advancesText.dueColumn,
                                advancesText.amountColumn,
                            ]}
                        >
                            {instalments.map((row) => (
                                <tr key={row.number}>
                                    <td className={`${cell} tabular-nums`}>{row.number}</td>
                                    <td className={`${cell} tabular-nums`}>{row.dueDate}</td>
                                    <td className={`${cell} tabular-nums`}>{row.amount}</td>
                                </tr>
                            ))}
                        </Table>
                    </Panel>
                )}

                {ledger.length > 0 && (
                    <Panel id="ledger-heading" heading={advancesText.ledgerHeading}>
                        <p className="text-body text-ink">{advancesText.ledgerIntro}</p>
                        <Table headings={[advancesText.dateColumn, advancesText.typeColumn, advancesText.amountColumn]}>
                            {ledger.map((entry) => (
                                <tr key={entry.id}>
                                    <td className={`${cell} tabular-nums`}>{entry.date}</td>
                                    <td className={cell}>{advancesText.ledgerType[entry.type]}</td>
                                    <td className={`${cell} tabular-nums`}>
                                        {entry.credit ? `${advancesText.credit} ${entry.amount ?? ''}` : entry.amount}
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    </Panel>
                )}

                <Panel id="history-heading" heading={advancesText.historyHeading}>
                    <ul className="divide-y divide-border">
                        {events.map((event) => (
                            <li
                                key={event.id}
                                className="flex flex-col gap-1 py-3 sm:flex-row sm:justify-between sm:gap-4"
                            >
                                <div className="min-w-0">
                                    <p className="text-body text-ink">{advancesText.status[event.to]}</p>
                                    <p className="text-caption wrap-anywhere text-ink-muted">
                                        {[event.who ?? advancesText.system, event.reason].filter(Boolean).join('. ')}
                                    </p>
                                </div>
                                <p className="text-caption text-ink-muted tabular-nums">{event.when}</p>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </div>
        </AdminLayout>
    );
}
