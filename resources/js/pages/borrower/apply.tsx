import { useForm, useHttp } from '@inertiajs/react';
import { type ReactNode, type SubmitEvent, useEffect, useRef, useState } from 'react';
import { UploadForm, WaitingFileRow } from '@/components/documents/document-files';
import { FigureList } from '@/components/figure-list';
import { SelectField } from '@/components/form/select-field';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { PageHeading } from '@/components/page-heading';
import { PageSection } from '@/components/page-section';
import { StatusBadge } from '@/components/status-badge';
import { applyText } from '@/content/borrower';
import { documentsText } from '@/content/kyc';
import { chargeLabels } from '@/content/site';
import BorrowerLayout from '@/layouts/borrower-layout';
import { tidyAmount } from '@/lib/tidy-amount';
import type { AdvanceFigures } from '@/types/advance';

type DocumentGroup = {
    type: keyof typeof applyText.documents;
    complete: boolean;
    canUpload: boolean;
    files: { id: number; uploadedOn: string | null }[];
};

type Props = {
    employer: {
        name: string;
        payroll: boolean;
        paydayDay: number;
        maxTenureMonths: number;
    };
    // Only the documents ticked for the employer.
    documents: DocumentGroup[];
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
    // Never sent. The server uses it for a refusal that no answer would change.
    application: null;
};

type Errors = Partial<Record<string, string>>;

const emptyTerms: Terms = { amount: '', net_pay: '', other_loans: '', tenure_months: '1', repayment_date: '' };
const formId = 'application-form';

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

// The documents ticked for the employer (PHASES.md P2-19). Each file goes up on its own and
// waits on the server, so a slow connection never has to send them all at once.
function DocumentsSection({
    groups,
    maxFileMegabytes,
    errors,
}: {
    groups: DocumentGroup[];
    maxFileMegabytes: number;
    errors: Errors;
}) {
    return (
        <section aria-labelledby="documents-heading" className="space-y-6">
            <div>
                <h2 id="documents-heading" className="text-section-heading text-ink">
                    {applyText.documentsHeading}
                </h2>
                <p className="mt-2 text-body text-ink">{applyText.documentsIntro}</p>
            </div>
            <StatusMessage />
            {groups.map((group) => (
                <section
                    key={group.type}
                    aria-labelledby={`documents-${group.type}`}
                    className="rounded-lg border border-border bg-white p-4 md:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h3 id={`documents-${group.type}`} className="text-card-heading text-ink">
                            {applyText.documents[group.type].heading}
                        </h3>
                        <StatusBadge tone={group.complete ? 'success' : 'neutral'}>
                            {group.complete ? documentsText.complete : documentsText.needed}
                        </StatusBadge>
                    </div>
                    <p className="mt-2 text-body text-ink-muted">{applyText.documents[group.type].helper}</p>

                    {group.files.length > 0 && (
                        <ul className="mt-4 space-y-3">
                            {group.files.map((file, index) => (
                                <WaitingFileRow
                                    key={file.id}
                                    number={index + 1}
                                    uploadedOn={file.uploadedOn}
                                    removeUrl={route('borrower.advances.documents.destroy', file.id)}
                                />
                            ))}
                        </ul>
                    )}

                    {group.canUpload && (
                        <UploadForm
                            type={group.type}
                            uploadUrl={route('borrower.advances.documents.store')}
                            buttonLabel={applyText.documents[group.type].button}
                            maxFileMegabytes={maxFileMegabytes}
                            missing={group.complete ? undefined : errors[group.type]}
                        />
                    )}
                </section>
            ))}
        </section>
    );
}

// Applying for an advance (PHASES.md P2-04). The borrower sees the charges, worked out by the
// server, before the submit button appears. Changing an answer clears them.
export default function Apply({
    employer,
    documents,
    earliestDate,
    latestDate,
    maxFileMegabytes,
    applicationKey,
}: Props) {
    const form = useForm<Fields>({ ...emptyTerms, application_key: applicationKey, application: null });
    const quote = useHttp<Terms, AdvanceFigures>(emptyTerms);
    const [figures, setFigures] = useState<AdvanceFigures | null>(null);
    const [quoteErrors, setQuoteErrors] = useState<Errors>({});
    const [failed, setFailed] = useState(false);
    const latest = useRef(0);
    const element = useRef<HTMLDivElement>(null);

    const errors: Errors = { ...form.errors, ...quoteErrors };
    const errorKeys = Object.keys(errors).join();

    useEffect(() => {
        if (errorKeys !== '') element.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [errorKeys]);

    const summary = useRef<HTMLDivElement>(null);
    useEffect(() => {
        // The button now submits an application. Show the full quote first and move
        // keyboard focus off that button so an extra Enter cannot submit by mistake.
        if (figures !== null && summary.current) {
            summary.current.focus({ preventScroll: true });
            summary.current.scrollIntoView({ block: 'start' });
        }
    }, [figures]);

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
            form.post(route('borrower.advances.store'));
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

    return (
        <BorrowerLayout title={applyText.heading}>
            <PageSection tone="surface" compact>
                <div ref={element} className="mx-auto max-w-2xl space-y-6">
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

                    {/* Ends before the documents, because each upload is a form of its own. */}
                    <form id={formId} onSubmit={submit} noValidate className="space-y-6">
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
                    </form>

                    {documents.length > 0 && (
                        <DocumentsSection groups={documents} maxFileMegabytes={maxFileMegabytes} errors={errors} />
                    )}

                    <div aria-live="polite">
                        {figures !== null && (
                            <div
                                ref={summary}
                                tabIndex={-1}
                                aria-labelledby="charges-heading"
                                role="region"
                                className="settle scroll-mt-4 rounded-lg focus-visible:outline-2 focus-visible:outline-emerald"
                            >
                                <Panel id="charges-heading" heading={applyText.chargesHeading}>
                                    <FigureList rows={chargeRows(figures)} />
                                    <p className="text-caption text-ink-muted">{applyText.chargesNote}</p>
                                </Panel>
                            </div>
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

                    <SubmitButton fullWidth form={formId} processing={quote.processing || form.processing}>
                        {figures === null ? applyText.calculate : applyText.submit}
                    </SubmitButton>
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
