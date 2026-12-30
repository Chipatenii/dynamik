import { Link, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type SubmitEvent, useId, useState } from 'react';
import { ButtonLink } from '@/components/button-link';
import { type Confirmation, useConfirm } from '@/components/confirm-dialog';
import { ListMessage } from '@/components/page-heading';
import { StatusMessage } from '@/components/form/status-message';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';
import { adminConfirmText, kycReviewText } from '@/content/admin';
import { employerApplicationsText } from '@/content/admin-employer-applications';
import { applicationText } from '@/content/employer-application';
import { documentsText } from '@/content/kyc';
import AdminLayout from '@/layouts/admin-layout';
import type { ApplicantRole, ApplicationStatus, EmployerDocumentType } from '@/types/employer-application';
import { type ReviewStatus, reviewStatusTone } from '@/types/kyc';

type AnswerField = keyof typeof applicationText.fields;

type ReviewDocument = {
    id: number;
    reviewStatus: ReviewStatus;
    rejectionReason: string | null;
    uploadedOn: string | null;
    url: string;
};

type Props = {
    application: {
        id: number;
        status: Exclude<ApplicationStatus, 'draft'>;
        applicantRole: ApplicantRole;
        phoneConfirmed: boolean;
        submittedOn: string | null;
        decidedOn: string | null;
        reviewer: string | null;
        decisionReason: string | null;
        incorporationDate: string | null;
        answers: Record<AnswerField, string | number | null>;
        staffSplitAddsUp: boolean;
    };
    canReview: boolean;
    canApprove: boolean;
    canSetUp: boolean;
    employerUrl: string | null;
    today: string;
    documents: { type: EmployerDocumentType; required: boolean; documents: ReviewDocument[] }[];
};

const text = employerApplicationsText;
const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';
const secondaryButton = `inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border py-2 text-center sm:w-auto border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark ${focusRing}`;
const dangerButton = `inline-flex min-h-11 w-full items-center justify-center rounded-md border py-2 text-center sm:w-auto border-danger bg-white px-4 text-body text-danger ${focusRing}`;

const statusTone: Record<Props['application']['status'], BadgeTone> = {
    submitted: 'info',
    changes_requested: 'neutral',
    approved: 'success',
    rejected: 'danger',
};

const groups: { heading: string; fields: AnswerField[] }[] = [
    {
        heading: applicationText.companyHeading,
        fields: [
            'legal_name',
            'trading_name',
            'pacra_number',
            'tpin',
            'business_line',
            'physical_address',
            'official_email',
            'website',
        ],
    },
    {
        heading: applicationText.contactsHeading,
        fields: [
            'hr_name',
            'hr_job_title',
            'hr_phone',
            'hr_email',
            'payroll_name',
            'payroll_job_title',
            'payroll_phone',
            'payroll_email',
        ],
    },
    {
        heading: applicationText.workforceHeading,
        fields: [
            'total_employees',
            'permanent_employees',
            'fixed_term_employees',
            'casual_employees',
            'average_gross_payroll',
            'pay_day',
        ],
    },
    {
        heading: applicationText.preferencesHeading,
        fields: ['programme', 'preferred_limit', 'minimum_service_months', 'repayment_method'],
    },
];

// An answer in words: chosen options by their label, and nothing given said plainly.
function shown(field: AnswerField, value: string | number | null): string {
    if (value === null || value === '') {
        return text.notGiven;
    }

    if (field === 'programme' && (value === 'one_month' || value === 'several_months')) {
        return applicationText.programmes[value];
    }

    if (field === 'repayment_method' && (value === 'payroll_deduction' || value === 'direct_settlement')) {
        return applicationText.repaymentMethods[value];
    }

    return String(value);
}

function ReasonField({
    id,
    value,
    onChange,
    error,
    helper,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    error: string | undefined;
    helper?: string;
}) {
    return (
        <div>
            <label htmlFor={id} className="block text-body text-ink">
                {text.reviewReasonLabel}
            </label>
            <textarea
                id={id}
                name="reason"
                rows={3}
                maxLength={500}
                value={value}
                onChange={(event) => {
                    onChange(event.target.value);
                }}
                aria-invalid={error !== undefined}
                aria-describedby={[
                    helper === undefined ? null : `${id}-helper`,
                    error === undefined ? null : `${id}-error`,
                ]
                    .filter((part) => part !== null)
                    .join(' ')}
                className={`mt-2 block w-full rounded-sm border bg-white p-3 text-body text-ink ${focusRing} ${error === undefined ? 'border-border' : 'border-danger'}`}
            />
            {helper !== undefined && (
                <p id={`${id}-helper`} className="mt-2 text-caption text-ink-muted">
                    {helper}
                </p>
            )}
            {error !== undefined && (
                <p id={`${id}-error`} className="mt-2 text-caption text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}

function DocumentReview({ document }: { document: ReviewDocument }) {
    const id = useId();
    const [rejecting, setRejecting] = useState(false);
    const accept = useForm({ decision: 'accepted' });
    const reject = useForm({ decision: 'rejected', reason: '' });
    const reviewRoute = route('admin.employer-applications.documents.review', document.id);

    function submitReject(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        reject.post(reviewRoute, {
            preserveScroll: true,
            onSuccess: () => {
                setRejecting(false);
                reject.reset('reason');
            },
        });
    }

    if (rejecting) {
        return (
            <form onSubmit={submitReject} noValidate className="space-y-3">
                <ReasonField
                    id={`${id}-reason`}
                    value={reject.data.reason}
                    onChange={(value) => {
                        reject.setData('reason', value);
                    }}
                    error={reject.errors.reason}
                    helper={text.reviewReasonHelper}
                />
                <FormActions>
                    <SubmitButton processing={reject.processing} variant="danger">
                        {kycReviewText.confirmReject}
                    </SubmitButton>
                    <button
                        type="button"
                        onClick={() => {
                            setRejecting(false);
                            reject.clearErrors();
                        }}
                        className={secondaryButton}
                    >
                        {kycReviewText.cancel}
                    </button>
                </FormActions>
            </form>
        );
    }

    return (
        <FormActions>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    accept.post(reviewRoute, { preserveScroll: true });
                }}
            >
                <SubmitButton processing={accept.processing} variant="secondary">
                    {kycReviewText.accept}
                </SubmitButton>
            </form>
            <button
                type="button"
                onClick={() => {
                    setRejecting(true);
                }}
                className={dangerButton}
            >
                {kycReviewText.reject}
            </button>
        </FormActions>
    );
}

// Sending back or rejecting, each with the reason the applicant will see.
function ReasonDecision({
    intro,
    openLabel,
    saveLabel,
    action,
    confirmation,
}: {
    intro: string;
    openLabel: string;
    saveLabel: string;
    action: string;
    confirmation: Omit<Confirmation, 'button' | 'variant'>;
}) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const { ask, dialog } = useConfirm();

    return (
        <div className="space-y-3 border-t border-border pt-6">
            <p className="text-body text-ink">{intro}</p>
            {open ? (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        const save = () => {
                            form.post(action, { preserveScroll: true });
                        };

                        // Without a reason the server's message asks for one (PHASES.md P1-R2).
                        if (form.data.reason.trim() === '') save();
                        else ask({ ...confirmation, button: saveLabel, variant: 'danger' }, save);
                    }}
                    noValidate
                    className="space-y-3"
                >
                    <ReasonField
                        id={`${id}-reason`}
                        value={form.data.reason}
                        onChange={(value) => {
                            form.setData('reason', value);
                        }}
                        error={form.errors.reason}
                    />
                    <FormActions>
                        <SubmitButton processing={form.processing} variant="danger">
                            {saveLabel}
                        </SubmitButton>
                        <button
                            type="button"
                            onClick={() => {
                                setOpen(false);
                                form.clearErrors();
                            }}
                            className={secondaryButton}
                        >
                            {kycReviewText.cancel}
                        </button>
                    </FormActions>
                    {dialog}
                </form>
            ) : (
                <button
                    type="button"
                    onClick={() => {
                        setOpen(true);
                    }}
                    className={dangerButton}
                >
                    {openLabel}
                </button>
            )}
        </div>
    );
}

function ApproveForm({
    applicationId,
    name,
    canApprove,
}: {
    applicationId: number;
    name: string;
    canApprove: boolean;
}) {
    const form = useForm({ incorporation_date: '' });
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const save = () => {
                    form.post(route('admin.employer-applications.approve', applicationId), { preserveScroll: true });
                };

                // Without the date the server's message asks for it (PHASES.md P1-R2).
                if (form.data.incorporation_date === '') save();
                else ask({ action: adminConfirmText.approveApplication, name, button: text.approveButton }, save);
            }}
            noValidate
            className="space-y-4"
        >
            <TextField
                id="incorporation_date"
                name="incorporation_date"
                type="date"
                label={text.incorporationDateLabel}
                value={form.data.incorporation_date}
                onChange={(value) => {
                    form.setData('incorporation_date', value);
                }}
                error={form.errors.incorporation_date}
            />
            <SubmitButton processing={form.processing} disabled={!canApprove}>
                {text.approveButton}
            </SubmitButton>
            {dialog}
        </form>
    );
}

// One employer application for staff (DYN-CR-002, PHASES.md P1-D4). Only approvers see the
// review controls; the server checks the permission again on every action.
export default function EmployerApplicationReview({
    application,
    canReview,
    canApprove,
    canSetUp,
    employerUrl,
    documents,
}: Props) {
    const { errors } = usePage().props;
    const title = String(application.answers.legal_name ?? text.heading);

    const facts: { label: string; value: string | null }[] = [
        { label: text.submittedOnLabel, value: application.submittedOn },
        { label: text.applicantLabel, value: text.applicantRoles[application.applicantRole] },
        { label: text.decidedOnLabel, value: application.status === 'submitted' ? null : application.decidedOn },
        { label: text.reviewerLabel, value: application.status === 'submitted' ? null : application.reviewer },
        { label: text.incorporationLabel, value: application.incorporationDate },
    ];

    return (
        <AdminLayout title={title}>
            <div className="max-w-4xl space-y-6">
                <Link
                    href={route('admin.employer-applications.index')}
                    className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    {text.backToList}
                </Link>
                <h1 className="text-page-title wrap-anywhere text-ink">{title}</h1>
                <StatusMessage />
                {errors.review !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.review}
                    </p>
                )}

                <dl className="grid gap-4 rounded-lg border border-border bg-white p-4 md:grid-cols-3 md:p-6">
                    <div>
                        <dt className="text-caption text-ink-muted">{text.statusLabel}</dt>
                        <dd>
                            <StatusBadge tone={statusTone[application.status]}>
                                {text.status[application.status]}
                            </StatusBadge>
                        </dd>
                    </div>
                    {facts
                        .filter((fact) => fact.value !== null)
                        .map((fact) => (
                            <div key={fact.label}>
                                <dt className="text-caption text-ink-muted">{fact.label}</dt>
                                <dd className="text-body text-ink tabular-nums">{fact.value}</dd>
                            </div>
                        ))}
                    {application.decisionReason !== null && (
                        <div className="md:col-span-3">
                            <dt className="text-caption text-ink-muted">{text.reasonLabel}</dt>
                            <dd className="text-body wrap-anywhere text-ink">{application.decisionReason}</dd>
                        </div>
                    )}
                </dl>

                {canSetUp && (
                    <section
                        aria-label={text.setUpButton}
                        className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6"
                    >
                        <p className="text-body text-ink">{text.setUpIntro}</p>
                        <ButtonLink href={route('admin.employer-applications.set-up', application.id)}>
                            {text.setUpButton}
                        </ButtonLink>
                    </section>
                )}
                {employerUrl !== null && (
                    <div>
                        <ButtonLink href={employerUrl} variant="secondary">
                            {text.openEmployer}
                        </ButtonLink>
                    </div>
                )}

                {groups.map((group) => (
                    <section
                        key={group.heading}
                        aria-label={group.heading}
                        className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6"
                    >
                        <h2 className="text-card-heading text-ink">{group.heading}</h2>
                        {group.heading === applicationText.workforceHeading && !application.staffSplitAddsUp && (
                            <p role="alert" className="text-body text-danger">
                                {text.staffSplitWrong}
                            </p>
                        )}
                        <dl className="grid gap-4 md:grid-cols-2">
                            {group.fields.map((field) => (
                                <div key={field}>
                                    <dt className="text-caption text-ink-muted">{applicationText.fields[field]}</dt>
                                    <dd className="text-body wrap-anywhere text-ink">
                                        {shown(field, application.answers[field])}
                                        {!application.phoneConfirmed &&
                                            field === `${application.applicantRole}_phone` && (
                                                <span className="ml-2 inline-block">
                                                    <StatusBadge tone="neutral">{text.phoneNotConfirmed}</StatusBadge>
                                                </span>
                                            )}
                                    </dd>
                                </div>
                            ))}
                            {group.heading === applicationText.workforceHeading && (
                                <div>
                                    <dt className="text-caption text-ink-muted">{applicationText.frequencyLabel}</dt>
                                    <dd className="text-body text-ink">{applicationText.monthly}</dd>
                                </div>
                            )}
                        </dl>
                    </section>
                ))}

                <h2 className="text-section-heading text-ink">{applicationText.documentsHeading}</h2>
                {documents.map((group) => (
                    <section
                        key={group.type}
                        aria-labelledby={`review-${group.type}`}
                        className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h3 id={`review-${group.type}`} className="text-card-heading text-ink">
                                {applicationText.documentTypes[group.type].heading}
                            </h3>
                            {!group.required && <StatusBadge tone="neutral">{applicationText.optional}</StatusBadge>}
                        </div>
                        {group.documents.length === 0 && <p className="text-body text-ink-muted">{text.noFiles}</p>}
                        <ul className="space-y-4">
                            {group.documents.map((document, index) => (
                                <li key={document.id} className="space-y-3 rounded-md border border-border p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="text-body text-ink">{`${documentsText.fileNumber} ${String(index + 1)}`}</p>
                                        <StatusBadge tone={reviewStatusTone[document.reviewStatus]}>
                                            {documentsText.review[document.reviewStatus]}
                                        </StatusBadge>
                                    </div>
                                    {document.uploadedOn !== null && (
                                        <p className="text-caption text-ink-muted tabular-nums">{`${kycReviewText.uploadedOn} ${document.uploadedOn}`}</p>
                                    )}
                                    {document.rejectionReason !== null && (
                                        <p className="text-body wrap-anywhere text-ink">
                                            <span className="font-semibold">{text.reasonLabel}</span>{' '}
                                            {document.rejectionReason}
                                        </p>
                                    )}
                                    {/* A plain link, so the browser downloads the file. The signed address expires after a few minutes. */}
                                    <a href={document.url} className={secondaryButton}>
                                        <Download aria-hidden="true" className="size-4" />
                                        {kycReviewText.download}
                                    </a>
                                    {canReview && <DocumentReview document={document} />}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}

                {canReview && (
                    <section
                        aria-labelledby="application-decision"
                        className="space-y-6 rounded-lg border border-border bg-white p-4 md:p-6"
                    >
                        <h2 id="application-decision" className="text-card-heading text-ink">
                            {text.decisionHeading}
                        </h2>
                        <p className="text-body text-ink">{text.decisionIntro}</p>
                        <ApproveForm applicationId={application.id} name={title} canApprove={canApprove} />
                        <ReasonDecision
                            intro={text.requestChangesIntro}
                            openLabel={text.requestChangesButton}
                            saveLabel={text.sendBackButton}
                            action={route('admin.employer-applications.request-changes', application.id)}
                            confirmation={{ action: adminConfirmText.sendBackApplication, name: title }}
                        />
                        <ReasonDecision
                            intro={text.rejectIntro}
                            openLabel={text.rejectButton}
                            saveLabel={text.rejectButton}
                            action={route('admin.employer-applications.reject', application.id)}
                            confirmation={{ action: adminConfirmText.rejectApplication, name: title, final: true }}
                        />
                    </section>
                )}
                {!canReview && application.status === 'submitted' && <ListMessage>{text.viewOnly}</ListMessage>}
            </div>
        </AdminLayout>
    );
}
