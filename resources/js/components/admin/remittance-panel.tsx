import { useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useId } from 'react';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { FigureList } from '@/components/figure-list';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { ResponsiveTable } from '@/components/responsive-table';
import { StatusBadge } from '@/components/status-badge';
import { adminConfirmText, advancesText, remittancesText } from '@/content/admin';

export type EmployerPayment = {
    owed: string;
    credit: string | null;
    today: string;
    canRecord: boolean;
    canReverse: boolean;
    // Uploaded by the employer, waiting for Accounts to record the money.
    proof: { uploadedOn: string; url: string | null } | null;
    rows: {
        id: number;
        receivedOn: string | null;
        amount: string | null;
        reference: string | null;
        recordedBy: string | null;
        proofUrl: string | null;
        reversalReason: string | null;
    }[];
};

// A plain link, so the browser downloads the file. The signed address expires after a few minutes.
function ProofLink({ url }: { url: string }) {
    return (
        <a
            href={url}
            className="inline-flex min-h-11 items-center gap-2 text-body text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
        >
            <Download aria-hidden="true" className="size-4 shrink-0" />
            {remittancesText.downloadProof}
        </a>
    );
}

// Asks first once the amount and reference are given. Without them the server's messages ask
// for what is missing.
function RecordForm({ scheduleId, employer, today }: { scheduleId: number; employer: string; today: string }) {
    const id = useId();
    const form = useForm({ amount: '', reference: '', received_on: today });
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const save = () => {
                    form.post(route('admin.remittances.store', scheduleId), {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                        },
                    });
                };

                if (form.data.amount.trim() === '' || form.data.reference.trim() === '') save();
                else
                    ask(
                        {
                            action: adminConfirmText.recordRemittance,
                            name: employer,
                            button: remittancesText.record,
                        },
                        save,
                    );
            }}
            noValidate
            className="grid gap-4 sm:grid-cols-2"
        >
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
                <SubmitButton processing={form.processing}>{remittancesText.record}</SubmitButton>
            </div>
            {dialog}
        </form>
    );
}

// What the employer owes for this payday, their proof of payment, and what Accounts recorded
// (PHASES.md P2-E3). Mistakes are reversed with a reason.
export function RemittancePanel({
    scheduleId,
    employer,
    payment,
}: {
    scheduleId: number;
    employer: string;
    payment: EmployerPayment;
}) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    return (
        <section
            aria-labelledby="remittance-heading"
            className="space-y-6 rounded-lg border border-border bg-white p-4 md:p-6"
        >
            <h2 id="remittance-heading" className="text-card-heading text-ink">
                {remittancesText.heading}
            </h2>
            {errors.remittance !== undefined && (
                <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                    {errors.remittance}
                </p>
            )}
            <FigureList
                rows={[
                    [remittancesText.owedLabel, payment.owed],
                    [remittancesText.creditLabel, payment.credit],
                ]}
            />
            {payment.proof !== null && (
                <div>
                    <p className="text-body text-ink">{`${remittancesText.proofWaiting} ${payment.proof.uploadedOn}`}</p>
                    {payment.proof.url !== null && <ProofLink url={payment.proof.url} />}
                </div>
            )}
            {payment.canRecord && (
                <div className="space-y-3">
                    <h3 className="text-body font-semibold text-ink">{remittancesText.recordHeading}</h3>
                    <p className="text-body text-ink">{remittancesText.recordIntro}</p>
                    <RecordForm scheduleId={scheduleId} employer={employer} today={payment.today} />
                </div>
            )}
            {payment.rows.length === 0 ? (
                <p className="text-body text-ink">{remittancesText.empty}</p>
            ) : (
                <ResponsiveTable
                    rows={payment.rows}
                    rowKey={(row) => row.id}
                    columns={[
                        { heading: advancesText.receivedOnColumn, format: 'date', render: (row) => row.receivedOn },
                        { heading: advancesText.amountColumn, format: 'number', render: (row) => row.amount },
                        {
                            heading: advancesText.referenceColumn,
                            render: (row) => (
                                <>
                                    <p className="wrap-anywhere">{row.reference}</p>
                                    {row.proofUrl !== null && <ProofLink url={row.proofUrl} />}
                                </>
                            ),
                        },
                        { heading: advancesText.recordedByColumn, render: (row) => row.recordedBy },
                        {
                            heading: advancesText.statusColumn,
                            render: (row) => (
                                <div className="space-y-2">
                                    <StatusBadge tone={row.reversalReason === null ? 'success' : 'neutral'}>
                                        {row.reversalReason === null ? advancesText.counted : advancesText.reversed}
                                    </StatusBadge>
                                    {row.reversalReason !== null && (
                                        <p className="text-caption wrap-anywhere text-ink-muted">
                                            {row.reversalReason}
                                        </p>
                                    )}
                                    {payment.canReverse && row.reversalReason === null && (
                                        <ReasonForm
                                            label={remittancesText.reverse}
                                            fieldLabel={remittancesText.reverseReasonLabel}
                                            cancelLabel={remittancesText.cancel}
                                            action={route('admin.remittances.reverse', row.id)}
                                            confirmation={{
                                                action: adminConfirmText.reverseRemittance,
                                                name: employer,
                                                final: true,
                                            }}
                                        />
                                    )}
                                </div>
                            ),
                        },
                    ]}
                />
            )}
        </section>
    );
}
