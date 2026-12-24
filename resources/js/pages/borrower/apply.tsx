import { useForm, useHttp } from '@inertiajs/react';
import { type ReactNode, type SubmitEvent, useEffect, useRef, useState } from 'react';
import { FigureList } from '@/components/figure-list';
import { FileField } from '@/components/form/file-field';
import { SelectField } from '@/components/form/select-field';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { PageHeading } from '@/components/page-heading';
import { PageSection } from '@/components/page-section';
import { applyText } from '@/content/borrower';
import { documentsText } from '@/content/kyc';
import { chargeLabels } from '@/content/site';
import BorrowerLayout from '@/layouts/borrower-layout';
import { tidyAmount } from '@/lib/tidy-amount';
import type { AdvanceFigures } from '@/types/advance';

type Props = {
    employer: {
        name: string;
        payroll: boolean;
        paydayDay: number;
        maxTenureMonths: number;
        preApprovalFormRequired: boolean;
    };
    earliestDate: string;
    latestDate: string;
    maxFileMegabytes: number;
    applicationKey: string;
};

type Terms = {
    amount: string;
    net_pay: string;
    other_loans: string;
    tenure_months: string;
    repayment_date: string;
};

type Fields = Terms & {
    application_key: string;
    payslip: File | null;
    pre_approval_form: File | null;
    // Never sent. The server uses it for a refusal that no answer would change.
    application: null;
};

type Errors = Partial<Record<string, string>>;

const emptyTerms: Terms = { amount: '', net_pay: '', other_loans: '', tenure_months: '1', repayment_date: '' };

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

function chargeRows(figures: AdvanceFigures): [string, string | null][] {
    return [
        [chargeLabels.amount, figures.amount],
        [chargeLabels.applicationFee, figures.applicationFee],
        [chargeLabels.youReceive, figures.youReceive],
        [chargeLabels.charges, figures.charges],
        [chargeLabels.monthlyRepayment, figures.payroll ? figures.monthlyRepayment : null],
        [chargeLabels.totalRepayment, figures.totalRepayment],
        [figures.payroll ? chargeLabels.firstRepaymentDate : chargeLabels.repaymentDate, figures.firstRepaymentDate],
    ];
}

// Applying for an advance (PHASES.md P2-04). The borrower sees the charges, worked out by the
// server, before the submit button appears. Changing an answer clears them.
export default function Apply({ employer, earliestDate, latestDate, maxFileMegabytes, applicationKey }: Props) {
    const form = useForm<Fields>({
        ...emptyTerms,
        application_key: applicationKey,
        payslip: null,
        pre_approval_form: null,
        application: null,
    });
    const quote = useHttp<Terms, AdvanceFigures>(emptyTerms);
    const [figures, setFigures] = useState<AdvanceFigures | null>(null);
    const [quoteErrors, setQuoteErrors] = useState<Errors>({});
    const [failed, setFailed] = useState(false);
    const latest = useRef(0);
    const element = useRef<HTMLFormElement>(null);

    const errors: Errors = { ...form.errors, ...quoteErrors };
    const errorKeys = Object.keys(errors).join();

    useEffect(() => {
        if (errorKeys !== '') element.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [errorKeys]);

    function edit(field: keyof Terms, value: string) {
        // An answer still on its way back is for the old terms.
        latest.current += 1;
        if (quote.processing) quote.cancel();
        setFigures(null);
        setQuoteErrors({});
        setFailed(false);
        form.clearErrors(field, 'application');
        form.setData(field, value);
        quote.setData(field, value);
    }

    function calculate() {
        const request = ++latest.current;
        setQuoteErrors({});
        setFailed(false);
        form.clearErrors();
        void quote
            .post(route('borrower.advances.quote'), {
                onSuccess: (response) => {
                    if (request === latest.current) setFigures(response);
                },
                onError: (messages) => {
                    if (request === latest.current) setQuoteErrors(messages);
                },
            })
            .catch(() => {
                if (request === latest.current) setFailed(true);
            });
    }

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        if (quote.processing || form.processing) return;

        if (figures === null) {
            calculate();
        } else {
            form.post(route('borrower.advances.store'), { forceFormData: true });
        }
    }

    const amount = (field: 'amount' | 'net_pay' | 'other_loans', label: string, helper?: string) => (
        <TextField
            id={field}
            name={field}
            label={label}
            unit="ZMW"
            inputMode="decimal"
            autoComplete="off"
            value={form.data[field]}
            onChange={(value) => {
                edit(field, tidyAmount(value));
            }}
            helper={helper}
            error={errors[field]}
        />
    );

    const fileHelper = `${documentsText.fileHelperStart} ${String(maxFileMegabytes)} ${documentsText.fileHelperEnd}`;

    return (
        <BorrowerLayout title={applyText.heading}>
            <PageSection tone="surface" compact>
                <form ref={element} onSubmit={submit} noValidate className="mx-auto max-w-2xl space-y-6">
                    <PageHeading title={applyText.heading} />

                    <Panel id="employer-heading" heading={applyText.employerHeading}>
                        <dl className="space-y-4">
                            <div>
                                <dt className="text-caption text-ink-muted">{applyText.employerLabel}</dt>
                                <dd className="text-body wrap-anywhere text-ink">{employer.name}</dd>
                            </div>
                            <div>
                                <dt className="text-caption text-ink-muted">{applyText.paydayLabel}</dt>
                                <dd className="text-body text-ink">
                                    {`${applyText.paydayStart} ${String(employer.paydayDay)} ${applyText.paydayEnd}`}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-caption text-ink-muted">{applyText.methodLabel}</dt>
                                <dd className="text-body text-ink">
                                    {employer.payroll ? applyText.payrollMethod : applyText.directMethod}
                                </dd>
                            </div>
                        </dl>
                    </Panel>

                    <Panel id="pay-heading" heading={applyText.payHeading}>
                        {amount('net_pay', applyText.netPayLabel, applyText.netPayHelper)}
                        {amount('other_loans', applyText.otherLoansLabel, applyText.otherLoansHelper)}
                    </Panel>

                    <Panel id="advance-heading" heading={applyText.advanceHeading}>
                        {amount('amount', applyText.amountLabel)}
                        {employer.payroll ? (
                            <SelectField
                                id="tenure_months"
                                name="tenure_months"
                                label={applyText.monthsLabel}
                                value={form.data.tenure_months}
                                options={Array.from({ length: employer.maxTenureMonths }, (_, index) => ({
                                    value: String(index + 1),
                                    label: `${String(index + 1)} ${index === 0 ? applyText.month : applyText.months}`,
                                }))}
                                onChange={(value) => {
                                    edit('tenure_months', value);
                                }}
                                error={errors.tenure_months}
                            />
                        ) : (
                            <TextField
                                id="repayment_date"
                                name="repayment_date"
                                type="date"
                                label={applyText.dateLabel}
                                value={form.data.repayment_date}
                                onChange={(value) => {
                                    edit('repayment_date', value);
                                }}
                                min={earliestDate}
                                max={latestDate}
                                error={errors.repayment_date}
                            />
                        )}
                    </Panel>

                    <Panel id="documents-heading" heading={applyText.documentsHeading}>
                        <FileField
                            id="payslip"
                            name="payslip"
                            label={applyText.payslipLabel}
                            onChange={(file) => {
                                form.clearErrors('payslip');
                                form.setData('payslip', file);
                            }}
                            helper={fileHelper}
                            error={errors.payslip}
                        />
                        {employer.preApprovalFormRequired && (
                            <FileField
                                id="pre_approval_form"
                                name="pre_approval_form"
                                label={applyText.preApprovalLabel}
                                onChange={(file) => {
                                    form.clearErrors('pre_approval_form');
                                    form.setData('pre_approval_form', file);
                                }}
                                helper={fileHelper}
                                error={errors.pre_approval_form}
                            />
                        )}
                    </Panel>

                    <div aria-live="polite">
                        {figures !== null && (
                            <Panel id="charges-heading" heading={applyText.chargesHeading}>
                                <FigureList rows={chargeRows(figures)} />
                                <p className="text-caption text-ink-muted">{applyText.chargesNote}</p>
                            </Panel>
                        )}
                    </div>

                    {failed && (
                        <p role="alert" className="text-body text-danger">
                            {applyText.failed}
                        </p>
                    )}
                    {(errors.application ?? errors.application_key) !== undefined && (
                        <p role="alert" className="text-body text-danger">
                            {errors.application ?? errors.application_key}
                        </p>
                    )}

                    <SubmitButton processing={quote.processing || form.processing}>
                        {figures === null ? applyText.calculate : applyText.submit}
                    </SubmitButton>
                </form>
            </PageSection>
        </BorrowerLayout>
    );
}
