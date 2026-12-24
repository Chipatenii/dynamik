import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { type ReactNode, type SubmitEvent, useEffect, useRef } from 'react';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { FigureList } from '@/components/figure-list';
import { CheckboxField } from '@/components/form/checkbox-field';
import { SelectField } from '@/components/form/select-field';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { StatusBadge } from '@/components/status-badge';
import { advanceRequestsText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';
import { tidyAmount } from '@/lib/tidy-amount';
import { type AdvanceRequest, outcomeTone, repaymentPeriod } from '@/types/advance-request';

type Review = {
    declaredNetPay: string;
    netPay: string;
    documents: { type: keyof typeof advanceRequestsText.documents; url: string }[];
    earliestContractEnd: string;
    undertaking: string[];
    undertakingVersion: string;
    canApprove: boolean;
};

type Props = {
    advance: AdvanceRequest & { reason: string | null };
    // Only while the request waits for the employer.
    review: Review | null;
};

const linkStyle =
    'inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function Panel({ id, heading, children }: { id: string; heading: string; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
            <h2 id={id} className="text-card-heading text-ink">
                {heading}
            </h2>
            {children}
        </section>
    );
}

function ApproveForm({ advance, review }: { advance: AdvanceRequest; review: Review }) {
    const form = useForm({
        on_payroll: false,
        net_pay: review.netPay,
        past_probation: '',
        employment_type: '',
        contract_end_date: '',
        undertaking: false,
        undertaking_version: review.undertakingVersion,
    });
    const { ask, dialog } = useConfirm();
    const element = useRef<HTMLFormElement>(null);
    const errorKeys = Object.keys(form.errors).join();

    useEffect(() => {
        if (errorKeys !== '') element.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [errorKeys]);

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        // Approving starts Dynamik's checks and may send the offer, so it cannot be taken back.
        ask(
            {
                action: advanceRequestsText.confirmApprove,
                name: advance.name,
                final: true,
                button: advanceRequestsText.approve,
            },
            () => {
                form.post(route('employer.advances.approve', advance.id), { preserveScroll: true });
            },
        );
    }

    return (
        <form ref={element} onSubmit={submit} noValidate className="space-y-6">
            <Panel id="answers-heading" heading={advanceRequestsText.answersHeading}>
                <p className="text-body text-ink">{advanceRequestsText.answersIntro}</p>
                <CheckboxField
                    id="on_payroll"
                    name="on_payroll"
                    label={advanceRequestsText.onPayrollLabel}
                    helper={advanceRequestsText.onPayrollHelper}
                    checked={form.data.on_payroll}
                    onChange={(value) => {
                        form.setData('on_payroll', value);
                    }}
                    error={form.errors.on_payroll}
                />
                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="net_pay"
                        name="net_pay"
                        label={advanceRequestsText.netPayLabel}
                        helper={advanceRequestsText.netPayHelper}
                        unit="ZMW"
                        inputMode="decimal"
                        autoComplete="off"
                        value={form.data.net_pay}
                        onChange={(value) => {
                            form.setData('net_pay', tidyAmount(value));
                        }}
                        error={form.errors.net_pay}
                    />
                    <SelectField
                        id="past_probation"
                        name="past_probation"
                        label={advanceRequestsText.probationLabel}
                        placeholder={advanceRequestsText.choose}
                        value={form.data.past_probation}
                        options={[
                            { value: 'yes', label: advanceRequestsText.yes },
                            { value: 'no', label: advanceRequestsText.no },
                        ]}
                        onChange={(value) => {
                            form.setData('past_probation', value);
                        }}
                        error={form.errors.past_probation}
                    />
                    <SelectField
                        id="employment_type"
                        name="employment_type"
                        label={advanceRequestsText.contractLabel}
                        placeholder={advanceRequestsText.choose}
                        value={form.data.employment_type}
                        options={[
                            { value: 'permanent', label: advanceRequestsText.permanent },
                            { value: 'fixed_term', label: advanceRequestsText.fixedTerm },
                        ]}
                        onChange={(value) => {
                            form.setData('employment_type', value);
                        }}
                        error={form.errors.employment_type}
                    />
                    {form.data.employment_type === 'fixed_term' && (
                        <TextField
                            id="contract_end_date"
                            name="contract_end_date"
                            label={advanceRequestsText.contractEndLabel}
                            type="date"
                            min={review.earliestContractEnd}
                            value={form.data.contract_end_date}
                            onChange={(value) => {
                                form.setData('contract_end_date', value);
                            }}
                            error={form.errors.contract_end_date}
                        />
                    )}
                </div>
            </Panel>

            <Panel id="undertaking-heading" heading={advanceRequestsText.undertakingHeading}>
                {review.undertaking.map((paragraph) => (
                    <p key={paragraph} className="text-body text-ink">
                        {paragraph}
                    </p>
                ))}
                <CheckboxField
                    id="undertaking"
                    name="undertaking"
                    label={advanceRequestsText.undertakingLabel}
                    helper={advanceRequestsText.undertakingHelper}
                    checked={form.data.undertaking}
                    onChange={(value) => {
                        form.setData('undertaking', value);
                    }}
                    error={form.errors.undertaking ?? form.errors.undertaking_version}
                />
                <SubmitButton processing={form.processing}>{advanceRequestsText.approve}</SubmitButton>
            </Panel>
            {dialog}
        </form>
    );
}

// The employer checks one request, then approves or declines it (PHASES.md P2-X1).
export default function AdvanceRequestShow({ advance, review }: Props) {
    const { errors } = usePage().props;

    return (
        <EmployerLayout title={`${advanceRequestsText.heading} ${advance.name}`}>
            <div className="max-w-4xl space-y-6">
                <Link href={route('employer.advances.index')} className={linkStyle}>
                    <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                    {advanceRequestsText.back}
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-page-title wrap-anywhere text-ink">{advance.name}</h1>
                    <StatusBadge tone={outcomeTone[advance.outcome]}>
                        {advanceRequestsText.outcome[advance.outcome]}
                    </StatusBadge>
                </div>
                <StatusMessage />
                {errors.decision !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.decision}
                    </p>
                )}

                <Panel id="request-heading" heading={advanceRequestsText.requestHeading}>
                    <FigureList
                        rows={[
                            [advanceRequestsText.numberLabel, advance.employeeNumber],
                            [advanceRequestsText.amountLabel, advance.amount],
                            [
                                advanceRequestsText.methodLabel,
                                advance.payroll ? advanceRequestsText.payroll : advanceRequestsText.direct,
                            ],
                            [advanceRequestsText.periodLabel, repaymentPeriod(advance.months)],
                            [advanceRequestsText.repaymentDateLabel, advance.repaymentDate],
                            [advanceRequestsText.appliedLabel, advance.appliedOn],
                            [advanceRequestsText.declaredNetPayLabel, review?.declaredNetPay ?? null],
                            [advanceRequestsText.reasonLabel, advance.reason],
                        ]}
                    />
                </Panel>

                {review !== null && (
                    <>
                        <Panel id="documents-heading" heading={advanceRequestsText.documentsHeading}>
                            {review.documents.length === 0 ? (
                                <p className="text-body text-ink">{advanceRequestsText.documentsEmpty}</p>
                            ) : (
                                <ul className="flex flex-wrap gap-x-6">
                                    {review.documents.map((document) => (
                                        <li key={document.type}>
                                            <a href={document.url} className={linkStyle}>
                                                <Download aria-hidden="true" className="size-4 shrink-0" />
                                                {advanceRequestsText.documents[document.type]}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Panel>

                        {review.canApprove ? (
                            <ApproveForm advance={advance} review={review} />
                        ) : (
                            <p className="rounded-md border border-border bg-white p-4 text-body text-ink">
                                {advanceRequestsText.notOpen}
                            </p>
                        )}

                        <Panel id="decline-heading" heading={advanceRequestsText.declineHeading}>
                            <p className="text-body text-ink">{advanceRequestsText.declineIntro}</p>
                            <ReasonForm
                                label={advanceRequestsText.decline}
                                fieldLabel={advanceRequestsText.declineReasonLabel}
                                cancelLabel={advanceRequestsText.cancel}
                                action={route('employer.advances.decline', advance.id)}
                                confirmation={{
                                    action: advanceRequestsText.confirmDecline,
                                    name: advance.name,
                                    final: true,
                                }}
                            />
                        </Panel>
                    </>
                )}
            </div>
        </EmployerLayout>
    );
}
