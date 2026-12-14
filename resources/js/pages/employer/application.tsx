import { useForm, usePage } from '@inertiajs/react';
import type { HTMLAttributes, ReactNode, SubmitEvent } from 'react';
import { DocumentRow, type UploadedDocument, UploadForm } from '@/components/documents/document-files';
import { SelectField } from '@/components/form/select-field';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';
import { documentsText } from '@/content/kyc';
import { applicationText } from '@/content/employer-application';
import EmployerLayout from '@/layouts/employer-layout';
import type { ApplicantRole, ApplicationStatus, EmployerDocumentType } from '@/types/employer-application';

type AnswerField = keyof typeof applicationText.fields;
type Answers = Record<AnswerField, string>;

type DocumentGroup = {
    type: EmployerDocumentType;
    max: number;
    required: boolean;
    complete: boolean;
    canUpload: boolean;
    documents: UploadedDocument[];
};

type Props = {
    applicationStatus: ApplicationStatus;
    canChange: boolean;
    applicantRole: ApplicantRole;
    decisionReason: string | null;
    answers: Answers;
    missing: { answers: AnswerField[]; documents: EmployerDocumentType[]; staffSplit: boolean };
    maxFileMegabytes: number;
    documents: DocumentGroup[];
};

type FieldSpec = {
    field: AnswerField;
    type?: 'text' | 'email' | 'tel';
    inputMode?: HTMLAttributes<HTMLInputElement>['inputMode'];
    helper?: string;
    maxLength?: number;
};

const statusTone: Record<ApplicationStatus, BadgeTone> = {
    draft: 'neutral',
    submitted: 'info',
    changes_requested: 'danger',
    approved: 'success',
    rejected: 'danger',
};

const companyFields: FieldSpec[] = [
    { field: 'legal_name', maxLength: 255 },
    { field: 'trading_name', maxLength: 255 },
    { field: 'pacra_number', maxLength: 32 },
    { field: 'tpin', maxLength: 32 },
    { field: 'business_line', maxLength: 255 },
    { field: 'physical_address', maxLength: 500 },
    { field: 'official_email', type: 'email', maxLength: 255 },
    { field: 'website', maxLength: 255 },
];

const workforceFields: FieldSpec[] = [
    { field: 'total_employees', inputMode: 'numeric', maxLength: 7 },
    { field: 'permanent_employees', inputMode: 'numeric', maxLength: 7 },
    { field: 'fixed_term_employees', inputMode: 'numeric', maxLength: 7 },
    { field: 'casual_employees', inputMode: 'numeric', maxLength: 7 },
    { field: 'average_gross_payroll', inputMode: 'decimal', helper: applicationText.amountHelper, maxLength: 16 },
    { field: 'pay_day', inputMode: 'numeric', helper: applicationText.payDayHelper, maxLength: 2 },
];

const contactFields = (role: ApplicantRole): { field: AnswerField; label: string; spec: FieldSpec }[] => [
    {
        field: `${role}_name`,
        label: applicationText.contactFields.name,
        spec: { field: `${role}_name`, maxLength: 255 },
    },
    {
        field: `${role}_job_title`,
        label: applicationText.contactFields.jobTitle,
        spec: { field: `${role}_job_title`, maxLength: 255 },
    },
    {
        field: `${role}_phone`,
        label: applicationText.contactFields.phone,
        spec: { field: `${role}_phone`, type: 'tel', inputMode: 'tel', maxLength: 20 },
    },
    {
        field: `${role}_email`,
        label: applicationText.contactFields.email,
        spec: { field: `${role}_email`, type: 'email', maxLength: 255 },
    },
];

const programmeOptions = (['one_month', 'several_months'] as const).map((value) => ({
    value,
    label: applicationText.programmes[value],
}));

const repaymentOptions = (['payroll_deduction', 'direct_settlement'] as const).map((value) => ({
    value,
    label: applicationText.repaymentMethods[value],
}));

// What an answer reads as on the page, with chosen options in words.
function shown(field: AnswerField, value: string): string {
    if (field === 'programme' && (value === 'one_month' || value === 'several_months')) {
        return applicationText.programmes[value];
    }

    if (field === 'repayment_method' && (value === 'payroll_deduction' || value === 'direct_settlement')) {
        return applicationText.repaymentMethods[value];
    }

    return value;
}

function Card({ id, heading, children }: { id: string; heading: string; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className="rounded-lg border border-border bg-white p-4 sm:p-6">
            <h2 id={id} className="text-card-heading text-ink">
                {heading}
            </h2>
            <div className="mt-4">{children}</div>
        </section>
    );
}

function ReadOnlyAnswers({ answers, fields }: { answers: Answers; fields: AnswerField[] }) {
    return (
        <dl className="grid gap-4 md:grid-cols-2">
            {fields.map((field) => (
                <div key={field}>
                    <dt className="text-caption text-ink-muted">{applicationText.fields[field]}</dt>
                    <dd className="mt-1 text-body wrap-anywhere text-ink">{shown(field, answers[field])}</dd>
                </div>
            ))}
        </dl>
    );
}

function StatusCard({ status, decisionReason }: { status: ApplicationStatus; decisionReason: string | null }) {
    return (
        <div className="space-y-3 rounded-lg border border-border bg-white p-4 sm:p-6">
            <StatusBadge tone={statusTone[status]}>{applicationText.status[status]}</StatusBadge>
            <p className="text-body text-ink">{applicationText.statusMessage[status]}</p>
            {decisionReason !== null && (
                <p className="text-body wrap-anywhere text-ink">
                    <span className="font-semibold">{applicationText.reasonLabel}</span> {decisionReason}
                </p>
            )}
        </div>
    );
}

function MissingCard({ missing }: { missing: Props['missing'] }) {
    const items = [
        ...missing.answers.map((field) => applicationText.fields[field]),
        ...missing.documents.map((type) => applicationText.documentTypes[type].heading),
        ...(missing.staffSplit ? [applicationText.staffSplit] : []),
    ];

    if (items.length === 0) {
        return (
            <p role="status" className="rounded-md bg-emerald-tint p-4 text-body text-ink">
                {applicationText.readyText}
            </p>
        );
    }

    return (
        <Card id="application-missing" heading={applicationText.missingHeading}>
            <ul className="list-disc space-y-1 pl-6 text-body text-ink">
                {items.map((item) => (
                    <li key={item}>{item}</li>
                ))}
            </ul>
        </Card>
    );
}

function AnswersForm({ answers, applicantRole }: { answers: Answers; applicantRole: ApplicantRole }) {
    const form = useForm<Answers>(answers);

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(route('employer.application.update'), {
            preserveScroll: true,
            onSuccess: () => {
                form.setDefaults();
            },
        });
    }

    function input(spec: FieldSpec, label: string = applicationText.fields[spec.field]) {
        return (
            <TextField
                key={spec.field}
                id={spec.field}
                name={spec.field}
                type={spec.type ?? 'text'}
                label={label}
                value={form.data[spec.field]}
                onChange={(value) => {
                    form.setData(spec.field, value);
                }}
                error={form.errors[spec.field]}
                helper={spec.helper}
                inputMode={spec.inputMode}
                maxLength={spec.maxLength}
                autoComplete="off"
            />
        );
    }

    function contact(role: ApplicantRole) {
        const own = role === applicantRole;

        return (
            <fieldset className="space-y-6">
                <legend className="text-body font-semibold text-ink">
                    {role === 'hr' ? applicationText.hrHeading : applicationText.payrollHeading}
                </legend>
                {own && <p className="text-caption text-ink-muted">{applicationText.yourContact}</p>}
                <div className="grid gap-6 md:grid-cols-2">
                    {contactFields(role).map(({ field, label, spec }) =>
                        own && (field.endsWith('_phone') || field.endsWith('_email')) ? (
                            <div key={field}>
                                <p className="text-body text-ink">{label}</p>
                                <p className="mt-2 text-body wrap-anywhere text-ink-muted">{answers[field]}</p>
                            </div>
                        ) : (
                            input(spec, label)
                        ),
                    )}
                </div>
            </fieldset>
        );
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6">
            <Card id="application-company" heading={applicationText.companyHeading}>
                <div className="grid gap-6 md:grid-cols-2">{companyFields.map((spec) => input(spec))}</div>
            </Card>

            <Card id="application-contacts" heading={applicationText.contactsHeading}>
                <div className="space-y-8">
                    {contact('hr')}
                    {contact('payroll')}
                </div>
            </Card>

            <Card id="application-workforce" heading={applicationText.workforceHeading}>
                <div className="grid gap-6 md:grid-cols-2">
                    {workforceFields.map((spec) => input(spec))}
                    <div>
                        <p className="text-body text-ink">{applicationText.frequencyLabel}</p>
                        <p className="mt-2 text-body text-ink">{applicationText.monthly}</p>
                        <p className="mt-2 text-caption text-ink-muted">{applicationText.frequencyHelper}</p>
                    </div>
                </div>
            </Card>

            <Card id="application-preferences" heading={applicationText.preferencesHeading}>
                <p className="text-body text-ink-muted">{applicationText.preferencesIntro}</p>
                <div className="mt-6 grid gap-6 md:grid-cols-2">
                    <SelectField
                        id="programme"
                        name="programme"
                        label={applicationText.fields.programme}
                        value={form.data.programme}
                        options={programmeOptions}
                        placeholder={applicationText.chooseOption}
                        onChange={(value) => {
                            form.setData('programme', value);
                        }}
                        error={form.errors.programme}
                    />
                    {input({
                        field: 'preferred_limit',
                        inputMode: 'decimal',
                        helper: applicationText.amountHelper,
                        maxLength: 16,
                    })}
                    {input({ field: 'minimum_service_months', inputMode: 'numeric', maxLength: 3 })}
                    <SelectField
                        id="repayment_method"
                        name="repayment_method"
                        label={applicationText.fields.repayment_method}
                        value={form.data.repayment_method}
                        options={repaymentOptions}
                        placeholder={applicationText.chooseOption}
                        onChange={(value) => {
                            form.setData('repayment_method', value);
                        }}
                        error={form.errors.repayment_method}
                    />
                </div>
            </Card>

            <SubmitButton processing={form.processing}>{applicationText.saveButton}</SubmitButton>
        </form>
    );
}

function DocumentsSection({ groups, maxFileMegabytes }: { groups: DocumentGroup[]; maxFileMegabytes: number }) {
    return (
        <section aria-labelledby="application-documents" className="space-y-6">
            <div>
                <h2 id="application-documents" className="text-section-heading text-ink">
                    {applicationText.documentsHeading}
                </h2>
                <p className="mt-2 text-body text-ink">{applicationText.documentsIntro}</p>
            </div>
            {groups.map((group) => (
                <section
                    key={group.type}
                    aria-labelledby={`documents-${group.type}`}
                    className="rounded-lg border border-border bg-white p-4 sm:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h3 id={`documents-${group.type}`} className="text-card-heading text-ink">
                            {applicationText.documentTypes[group.type].heading}
                        </h3>
                        <StatusBadge tone={group.complete ? 'success' : 'neutral'}>
                            {group.complete
                                ? documentsText.complete
                                : group.required
                                  ? documentsText.needed
                                  : applicationText.optional}
                        </StatusBadge>
                    </div>
                    <p className="mt-2 text-body text-ink-muted">{applicationText.documentTypes[group.type].helper}</p>

                    {group.documents.length > 0 && (
                        <ul className="mt-4 space-y-3">
                            {group.documents.map((document, index) => (
                                <DocumentRow
                                    key={document.id}
                                    document={document}
                                    number={index + 1}
                                    removeUrl={route('employer.application.documents.destroy', document.id)}
                                />
                            ))}
                        </ul>
                    )}

                    {group.canUpload && (
                        <UploadForm
                            type={group.type}
                            uploadUrl={route('employer.application.documents.store')}
                            buttonLabel={applicationText.documentTypes[group.type].button}
                            maxFileMegabytes={maxFileMegabytes}
                        />
                    )}
                </section>
            ))}
        </section>
    );
}

function SendSection({ ready }: { ready: boolean }) {
    const form = useForm({});

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('employer.application.submit'), { preserveScroll: true });
    }

    return (
        <Card id="application-send" heading={applicationText.submitHeading}>
            <form onSubmit={submit} noValidate className="space-y-4">
                <p className="text-body text-ink">{applicationText.submitText}</p>
                <SubmitButton processing={form.processing} disabled={!ready}>
                    {applicationText.submitButton}
                </SubmitButton>
            </form>
        </Card>
    );
}

const allFields = Object.keys(applicationText.fields) as AnswerField[];

// The partnership application (DYN-CR-002, PHASES.md P1-D2 and P1-D3). The server checks
// every answer again, and what is still missing comes from the saved application.
export default function EmployerApplication({
    applicationStatus,
    canChange,
    applicantRole,
    decisionReason,
    answers,
    missing,
    maxFileMegabytes,
    documents,
}: Props) {
    const applicationError = usePage().props.errors.application;
    const ready = missing.answers.length === 0 && missing.documents.length === 0 && !missing.staffSplit;

    return (
        <EmployerLayout title={applicationText.heading}>
            <div className="mx-auto max-w-3xl space-y-6">
                <h1 className="text-page-title text-ink">{applicationText.heading}</h1>
                {canChange && <p className="text-body text-ink">{applicationText.intro}</p>}
                <StatusMessage />
                {applicationError !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {applicationError}
                    </p>
                )}

                <StatusCard status={applicationStatus} decisionReason={decisionReason} />

                {canChange ? (
                    <>
                        <MissingCard missing={missing} />
                        <AnswersForm answers={answers} applicantRole={applicantRole} />
                        <DocumentsSection groups={documents} maxFileMegabytes={maxFileMegabytes} />
                        <SendSection ready={ready} />
                    </>
                ) : (
                    <>
                        <Card id="application-answers" heading={applicationText.answersHeading}>
                            <ReadOnlyAnswers
                                answers={answers}
                                fields={allFields.filter((field) => answers[field] !== '')}
                            />
                        </Card>
                        <DocumentsSection groups={documents} maxFileMegabytes={maxFileMegabytes} />
                    </>
                )}
            </div>
        </EmployerLayout>
    );
}
