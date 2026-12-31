import { ResponsiveTable } from '@/components/responsive-table';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { type AdvanceRepayments, RepaymentsPanel } from '@/components/admin/repayments-panel';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { type DocumentLink, DocumentLinks } from '@/components/documents/document-links';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';
import { accountsText, adminConfirmText, advancesText, employersText, payoutsText } from '@/content/admin';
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
    application: {
        netPay: string | null;
        otherLoans: string | null;
        documents: DocumentLink<keyof typeof advancesText.documents>[];
    } | null;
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
    repayments: AdvanceRepayments | null;
    events: {
        id: number;
        from: AdvanceStatus | null;
        to: AdvanceStatus;
        who: string | null;
        reason: string | null;
        when: string | null;
    }[];
    canDecide: boolean;
    canClose: boolean;
};

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';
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

function figureRows(figures: AdvanceFigures): [string, string | null][] {
    return [
        [advancesText.amount, figures.amount],
        [advancesText.applicationFee, figures.applicationFee],
        [advancesText.youReceive, figures.youReceive],
        [advancesText.charges, figures.charges],
        [advancesText.monthlyRepayment, figures.monthlyRepayment],
        [advancesText.totalRepayment, figures.totalRepayment],
        [advancesText.payoutDate, figures.payoutDate],
        // Direct settlement is repaid once (PHASES.md P1-R1).
        [figures.payroll ? advancesText.firstRepaymentDate : advancesText.repaymentDate, figures.firstRepaymentDate],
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
    application,
    rules,
    offer,
    figures,
    instalments,
    payouts,
    ledger,
    repayments,
    events,
    canDecide,
    canClose,
}: Props) {
    const { errors } = usePage().props;
    const approve = useForm({});
    const { ask, dialog } = useConfirm();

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

                {canClose && (
                    <Panel id="close-heading" heading={advancesText.decisionHeading}>
                        <p className="text-body text-ink">{advancesText.closeIntro}</p>
                        <ReasonForm
                            label={advancesText.decline}
                            fieldLabel={advancesText.declineReasonLabel}
                            cancelLabel={advancesText.cancel}
                            action={route('admin.advances.decline', advance.id)}
                            confirmation={{ action: adminConfirmText.declineAdvance, name: advance.name, final: true }}
                        />
                    </Panel>
                )}

                {application !== null && (application.netPay !== null || application.documents.length > 0) && (
                    <Panel id="application-heading" heading={advancesText.applicationHeading}>
                        <FigureList
                            rows={[
                                [advancesText.declaredNetPay, application.netPay],
                                [advancesText.declaredOtherLoans, application.otherLoans],
                            ]}
                        />
                        {application.documents.length > 0 && (
                            <DocumentLinks documents={application.documents} labels={advancesText.documents} />
                        )}
                    </Panel>
                )}

                <div className={`grid items-start gap-6 ${offer === null && figures === null ? '' : 'lg:grid-cols-2'}`}>
                    <div className="space-y-5">
                        <Panel id="rules-heading" heading={advancesText.rulesHeading}>
                            {rules.length === 0 ? (
                                <p className="text-body text-ink">{advancesText.rulesEmpty}</p>
                            ) : (
                                <>
                                    <CheckResults results={rules.filter((result) => !result.passed)} />
                                    {rules.some((result) => result.passed) && (
                                        <details className="mt-3">
                                            <summary className="cursor-pointer py-3 font-semibold text-emerald-dark">
                                                {advancesText.passed} ({rules.filter((result) => result.passed).length})
                                            </summary>
                                            <CheckResults results={rules.filter((result) => result.passed)} />
                                        </details>
                                    )}
                                </>
                            )}
                        </Panel>

                        {canDecide && (
                            <Panel id="decision-heading" heading={advancesText.decisionHeading}>
                                <p className="text-body text-ink">{advancesText.decisionIntro}</p>
                                <FormActions>
                                    <form
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            // Approving sends the offer, which cannot be taken back.
                                            ask(
                                                {
                                                    action: adminConfirmText.approveAdvance,
                                                    name: advance.name,
                                                    final: true,
                                                    button: advancesText.approve,
                                                },
                                                () => {
                                                    approve.post(route('admin.advances.approve', advance.id), {
                                                        preserveScroll: true,
                                                    });
                                                },
                                            );
                                        }}
                                    >
                                        <SubmitButton processing={approve.processing}>
                                            {advancesText.approve}
                                        </SubmitButton>
                                    </form>
                                    <ReasonForm
                                        label={advancesText.decline}
                                        fieldLabel={advancesText.declineReasonLabel}
                                        cancelLabel={advancesText.cancel}
                                        action={route('admin.advances.decline', advance.id)}
                                        confirmation={{
                                            action: adminConfirmText.declineAdvance,
                                            name: advance.name,
                                            final: true,
                                        }}
                                    />
                                </FormActions>
                                {dialog}
                            </Panel>
                        )}
                    </div>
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
                        <ResponsiveTable
                            rows={payouts}
                            rowKey={(row) => row.id}
                            columns={[
                                { heading: advancesText.attemptColumn, format: 'number', render: (row) => row.attempt },
                                { heading: advancesText.amountColumn, format: 'number', render: (row) => row.amount },
                                {
                                    heading: advancesText.statusColumn,
                                    render: (row) => (
                                        <>
                                            <StatusBadge tone={payoutTone[row.status]}>
                                                {advancesText.payoutStatus[row.status]}
                                            </StatusBadge>
                                            {row.failureReason !== null && (
                                                <p className="mt-1 text-caption text-ink-muted">{row.failureReason}</p>
                                            )}
                                        </>
                                    ),
                                },
                                { heading: advancesText.referenceColumn, render: (row) => row.reference },
                                { heading: advancesText.paidOnColumn, format: 'date', render: (row) => row.paidOn },
                            ]}
                        />
                    </Panel>
                )}

                {repayments !== null && (
                    <RepaymentsPanel advanceId={advance.id} name={advance.name} repayments={repayments} />
                )}

                {instalments.length > 0 && (
                    <Panel id="schedule-heading" heading={advancesText.scheduleHeading}>
                        <ResponsiveTable
                            rows={instalments}
                            rowKey={(row) => row.number}
                            columns={[
                                {
                                    heading: advancesText.instalmentColumn,
                                    format: 'number',
                                    render: (row) => row.number,
                                },
                                { heading: advancesText.dueColumn, format: 'date', render: (row) => row.dueDate },
                                { heading: advancesText.amountColumn, format: 'number', render: (row) => row.amount },
                                { heading: advancesText.paidColumn, format: 'number', render: (row) => row.paid },
                                {
                                    heading: advancesText.statusColumn,
                                    render: (row) => (
                                        <StatusBadge tone={row.status === 'due' ? 'neutral' : 'success'}>
                                            {advancesText.instalmentStatus[row.status]}
                                        </StatusBadge>
                                    ),
                                },
                            ]}
                        />
                    </Panel>
                )}

                {ledger.length > 0 && (
                    <Panel id="ledger-heading" heading={advancesText.ledgerHeading}>
                        <p className="text-body text-ink">{advancesText.ledgerIntro}</p>
                        <ResponsiveTable
                            rows={ledger}
                            rowKey={(row) => row.id}
                            columns={[
                                { heading: advancesText.dateColumn, format: 'date', render: (entry) => entry.date },
                                {
                                    heading: advancesText.typeColumn,
                                    render: (entry) => advancesText.ledgerType[entry.type],
                                },
                                {
                                    heading: advancesText.amountColumn,
                                    format: 'number',
                                    render: (entry) =>
                                        entry.credit
                                            ? [advancesText.credit, entry.amount ?? ''].join(' ')
                                            : entry.amount,
                                },
                            ]}
                        />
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

function CheckResults({ results }: { results: Props['rules'] }) {
    return results.length === 0 ? null : (
        <ul className="divide-y divide-border">
            {results.map((result) => (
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
    );
}
