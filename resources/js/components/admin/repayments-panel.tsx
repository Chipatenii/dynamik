import { useForm, usePage } from '@inertiajs/react';
import { useId } from 'react';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { FigureList } from '@/components/figure-list';
import { SelectField } from '@/components/form/select-field';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { ResponsiveTable } from '@/components/responsive-table';
import { StatusBadge } from '@/components/status-badge';
import { adminConfirmText, advancesText } from '@/content/admin';

type Channel = keyof typeof advancesText.channel | 'employer_deduction';
type Kind = keyof typeof advancesText.kind;

export type AdvanceRepayments = {
    today: string;
    payroll: boolean;
    request: { kind: Kind; type: string; amount: string | null; requestedOn: string | null } | null;
    owed: { charges: string; penalties: string; principal: string; total: string } | null;
    canRecord: boolean;
    rows: {
        id: number;
        receivedOn: string;
        amount: string | null;
        charges: string | null;
        penalties: string | null;
        principal: string | null;
        fee: string | null;
        kind: Kind;
        channel: Channel;
        reference: string;
        recordedBy: string;
        reversalReason: string | null;
        canReverse: boolean;
    }[];
};

type Props = { advanceId: number; name: string; repayments: AdvanceRepayments };

// Asks first once the amount and reference are given (PHASES.md P1-R2). Without them the
// server's messages ask for what is missing.
function RecordForm({
    advanceId,
    name,
    today,
    kinds,
    kind,
}: {
    advanceId: number;
    name: string;
    today: string;
    kinds: Kind[];
    kind: Kind;
}) {
    const id = useId();
    const form = useForm<{ kind: string; amount: string; channel: string; reference: string; received_on: string }>({
        kind,
        amount: '',
        channel: '',
        reference: '',
        received_on: today,
    });
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const save = () => {
                    form.post(route('admin.advances.repayments.store', advanceId), {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                        },
                    });
                };

                if (form.data.amount.trim() === '' || form.data.reference.trim() === '') save();
                else
                    ask({ action: adminConfirmText.recordRepayment, name, button: advancesText.recordRepayment }, save);
            }}
            noValidate
            className="grid gap-4 sm:grid-cols-2"
        >
            <div className="sm:col-span-2">
                <SelectField
                    id={`${id}-kind`}
                    name="kind"
                    label={advancesText.kindLabel}
                    options={kinds.map((value) => ({ value, label: advancesText.kind[value] }))}
                    value={form.data.kind}
                    onChange={(value) => {
                        form.setData('kind', value);
                    }}
                    error={form.errors.kind}
                />
            </div>
            <TextField
                id={`${id}-amount`}
                name="amount"
                label={advancesText.receivedAmountLabel}
                unit="ZMW"
                inputMode="decimal"
                value={form.data.amount}
                onChange={(value) => {
                    form.setData('amount', value);
                }}
                error={form.errors.amount}
                maxLength={12}
            />
            <SelectField
                id={`${id}-channel`}
                name="channel"
                label={advancesText.channelLabel}
                placeholder={advancesText.channelPlaceholder}
                options={Object.entries(advancesText.channel).map(([value, label]) => ({ value, label }))}
                value={form.data.channel}
                onChange={(value) => {
                    form.setData('channel', value);
                }}
                error={form.errors.channel}
            />
            <TextField
                id={`${id}-reference`}
                name="reference"
                label={advancesText.receivedReferenceLabel}
                value={form.data.reference}
                onChange={(value) => {
                    form.setData('reference', value);
                }}
                error={form.errors.reference}
                maxLength={64}
            />
            <TextField
                id={`${id}-received-on`}
                name="received_on"
                type="date"
                label={advancesText.receivedOnLabel}
                max={today}
                value={form.data.received_on}
                onChange={(value) => {
                    form.setData('received_on', value);
                }}
                error={form.errors.received_on}
            />
            <div className="sm:col-span-2">
                <SubmitButton processing={form.processing}>{advancesText.recordRepayment}</SubmitButton>
            </div>
            {dialog}
        </form>
    );
}

// What is owed today, the form Accounts record money with, and every repayment so far
// (PHASES.md P2-10). Mistakes are reversed with a reason, newest first.
export function RepaymentsPanel({ advanceId, name, repayments }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };
    const { owed, rows, request } = repayments;
    const kinds: Kind[] = repayments.payroll
        ? ['standard', 'keep_tenure', 'shorten_tenure']
        : ['standard', 'interest_only'];
    const newest = rows.find((row) => row.canReverse);

    return (
        <section
            aria-labelledby="repayments-heading"
            className="space-y-6 rounded-lg border border-border bg-white p-4 md:p-6"
        >
            <h2 id="repayments-heading" className="text-card-heading text-ink">
                {advancesText.repaymentsHeading}
            </h2>
            {errors.repayment !== undefined && (
                <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                    {errors.repayment}
                </p>
            )}
            {owed !== null && (
                <div className="space-y-3">
                    <h3 className="text-body font-semibold text-ink">{advancesText.owedHeading}</h3>
                    <FigureList
                        rows={[
                            [advancesText.charges, owed.charges],
                            [advancesText.owedPenalties, owed.penalties],
                            [advancesText.owedPrincipal, owed.principal],
                            [advancesText.owedTotal, owed.total],
                        ]}
                    />
                </div>
            )}
            {request !== null && (
                <div className="space-y-3">
                    <h3 className="text-body font-semibold text-ink">{advancesText.requestHeading}</h3>
                    <FigureList
                        rows={[
                            [
                                advancesText.kindLabel,
                                request.type === 'full' ? advancesText.requestFull : advancesText.kind[request.kind],
                            ],
                            [advancesText.amountColumn, request.amount],
                            [advancesText.requestedOn, request.requestedOn],
                        ]}
                    />
                </div>
            )}
            {repayments.canRecord && (
                <div className="space-y-3">
                    <h3 className="text-body font-semibold text-ink">{advancesText.recordHeading}</h3>
                    <p className="text-body text-ink">{advancesText.recordIntro}</p>
                    <RecordForm
                        key={`${request?.kind ?? 'none'}-${String(rows[0]?.id ?? 0)}`}
                        advanceId={advanceId}
                        name={name}
                        today={repayments.today}
                        kinds={kinds}
                        kind={request?.kind ?? 'standard'}
                    />
                </div>
            )}
            {rows.length === 0 ? (
                <p className="text-body text-ink">{advancesText.repaymentsEmpty}</p>
            ) : (
                <ResponsiveTable
                    rows={rows}
                    rowKey={(row) => row.id}
                    columns={[
                        { heading: advancesText.receivedOnColumn, format: 'date', render: (row) => row.receivedOn },
                        { heading: advancesText.amountColumn, format: 'number', render: (row) => row.amount },
                        {
                            heading: advancesText.clearedColumn,
                            render: (row) => (
                                <dl className="space-y-1 text-caption">
                                    {[
                                        [advancesText.charges, row.charges],
                                        [advancesText.owedPenalties, row.penalties],
                                        [advancesText.owedPrincipal, row.principal],
                                        ...(row.fee === null ? [] : [[advancesText.newFee, row.fee]]),
                                    ].map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-ink-muted">{label}</dt>
                                            <dd className="text-ink tabular-nums">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            ),
                        },
                        {
                            heading: advancesText.referenceColumn,
                            render: (row) => (
                                <>
                                    <p className="wrap-anywhere">{row.reference}</p>
                                    <p className="text-caption text-ink-muted">
                                        {row.channel === 'employer_deduction'
                                            ? advancesText.deductedByEmployer
                                            : advancesText.channel[row.channel]}
                                    </p>
                                    <p className="text-caption text-ink-muted">{advancesText.kind[row.kind]}</p>
                                </>
                            ),
                        },
                        { heading: advancesText.recordedByColumn, render: (row) => row.recordedBy },
                        {
                            heading: advancesText.statusColumn,
                            render: (row) => (
                                <>
                                    <StatusBadge tone={row.reversalReason === null ? 'success' : 'neutral'}>
                                        {row.reversalReason === null ? advancesText.counted : advancesText.reversed}
                                    </StatusBadge>
                                    {row.reversalReason !== null && (
                                        <p className="mt-1 text-caption wrap-anywhere text-ink-muted">
                                            {row.reversalReason}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                    ]}
                />
            )}
            {newest !== undefined && (
                <ReasonForm
                    key={newest.id}
                    label={advancesText.reverseRepayment}
                    fieldLabel={advancesText.reverseReasonLabel}
                    cancelLabel={advancesText.cancel}
                    action={route('admin.repayments.reverse', newest.id)}
                    confirmation={{ action: adminConfirmText.reverseRepayment, name, final: true }}
                />
            )}
        </section>
    );
}
