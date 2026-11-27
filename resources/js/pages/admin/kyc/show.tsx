import { Link, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type SubmitEvent, useId, useState } from 'react';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { StatusBadge } from '@/components/status-badge';
import { kycReviewText } from '@/content/admin';
import { documentsText, kycStatusText } from '@/content/kyc';
import AdminLayout from '@/layouts/admin-layout';
import { type DocumentType, type KycStatus, kycStatusTone, type ReviewStatus, reviewStatusTone } from '@/types/kyc';

type ReviewDocument = {
    id: number;
    reviewStatus: ReviewStatus;
    rejectionReason: string | null;
    uploadedOn: string | null;
    url: string;
};

type Props = {
    borrower: {
        id: number;
        name: string;
        phone: string | null;
        nrc: string | null;
        kycStatus: KycStatus;
    };
    canReview: boolean;
    canApprove: boolean;
    canReturn: boolean;
    types: { type: DocumentType; documents: ReviewDocument[] }[];
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';
const secondaryButton = `inline-flex min-h-11 items-center gap-2 rounded-md border border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark ${focusRing}`;
const dangerButton = `inline-flex min-h-11 items-center rounded-md border border-danger bg-white px-4 text-body text-danger disabled:cursor-not-allowed disabled:border-border disabled:text-ink-muted ${focusRing}`;

function ReviewControls({ document }: { document: ReviewDocument }) {
    const id = useId();
    const [rejecting, setRejecting] = useState(false);
    const accept = useForm({ decision: 'accepted' });
    const reject = useForm({ decision: 'rejected', reason: '' });

    function submitReject(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        reject.post(route('admin.kyc.documents.review', document.id), {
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
                <label htmlFor={`${id}-reason`} className="block text-body text-ink">
                    {kycReviewText.rejectReasonLabel}
                </label>
                <textarea
                    id={`${id}-reason`}
                    name="reason"
                    rows={3}
                    maxLength={500}
                    value={reject.data.reason}
                    onChange={(event) => {
                        reject.setData('reason', event.target.value);
                    }}
                    aria-invalid={reject.errors.reason !== undefined}
                    aria-describedby={`${id}-helper${reject.errors.reason === undefined ? '' : ` ${id}-error`}`}
                    className={`block w-full rounded-sm border bg-white p-3 text-body text-ink ${focusRing} ${reject.errors.reason === undefined ? 'border-border' : 'border-danger'}`}
                />
                <p id={`${id}-helper`} className="text-caption text-ink-muted">
                    {kycReviewText.rejectReasonHelper}
                </p>
                {reject.errors.reason !== undefined && (
                    <p id={`${id}-error`} className="text-caption text-danger">
                        {reject.errors.reason}
                    </p>
                )}
                <div className="flex flex-wrap gap-3">
                    <SubmitButton processing={reject.processing}>{kycReviewText.confirmReject}</SubmitButton>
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
                </div>
            </form>
        );
    }

    return (
        <div className="flex flex-wrap gap-3">
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    accept.post(route('admin.kyc.documents.review', document.id), { preserveScroll: true });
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
        </div>
    );
}

function FinishButton({
    label,
    routeName,
    borrowerId,
    enabled,
    variant,
}: {
    label: string;
    routeName: string;
    borrowerId: number;
    enabled: boolean;
    variant: 'primary' | 'danger';
}) {
    const form = useForm({});

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(route(routeName, borrowerId));
            }}
        >
            <SubmitButton processing={form.processing} disabled={!enabled} variant={variant}>
                {label}
            </SubmitButton>
        </form>
    );
}

// KYC review of one borrower (PHASES.md P1-08).
export default function KycReview({ borrower, canReview, canApprove, canReturn, types }: Props) {
    const { errors } = usePage().props;

    return (
        <AdminLayout title={borrower.name}>
            <div className="max-w-4xl space-y-6">
                <Link
                    href={route('admin.kyc.index')}
                    className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark"
                >
                    {kycReviewText.backToQueue}
                </Link>
                <h1 className="text-page-title text-ink">{borrower.name}</h1>
                <StatusMessage />
                {errors.review !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.review}
                    </p>
                )}

                <dl className="grid gap-4 rounded-lg border border-border bg-white p-6 md:grid-cols-3">
                    <div>
                        <dt className="text-caption text-ink-muted">{kycReviewText.phoneLabel}</dt>
                        <dd className="text-body text-ink tabular-nums">{borrower.phone}</dd>
                    </div>
                    <div>
                        <dt className="text-caption text-ink-muted">{kycReviewText.nrcLabel}</dt>
                        <dd className="text-body text-ink tabular-nums">{borrower.nrc ?? kycReviewText.nrcHidden}</dd>
                    </div>
                    <div>
                        <dt className="text-caption text-ink-muted">{kycReviewText.statusLabel}</dt>
                        <dd>
                            <StatusBadge tone={kycStatusTone[borrower.kycStatus]}>
                                {kycStatusText.label[borrower.kycStatus]}
                            </StatusBadge>
                        </dd>
                    </div>
                </dl>

                {types.map((group) => (
                    <section
                        key={group.type}
                        aria-labelledby={`review-${group.type}`}
                        className="space-y-4 rounded-lg border border-border bg-white p-6"
                    >
                        <h2 id={`review-${group.type}`} className="text-card-heading text-ink">
                            {documentsText.types[group.type].heading}
                        </h2>
                        {group.documents.length === 0 && (
                            <p className="text-body text-ink-muted">{kycReviewText.noFiles}</p>
                        )}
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
                                        <p className="text-body text-ink">
                                            <span className="font-semibold">{kycReviewText.reasonLabel}</span>{' '}
                                            {document.rejectionReason}
                                        </p>
                                    )}
                                    <a href={document.url} className={secondaryButton}>
                                        <Download aria-hidden="true" className="size-4" />
                                        {kycReviewText.download}
                                    </a>
                                    {canReview && <ReviewControls document={document} />}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}

                {canReview && (
                    <section className="space-y-4 rounded-lg border border-border bg-white p-6">
                        <p className="text-body text-ink">{kycReviewText.finishIntro}</p>
                        <div className="flex flex-wrap gap-3">
                            <FinishButton
                                label={kycReviewText.approve}
                                routeName="admin.kyc.approve"
                                borrowerId={borrower.id}
                                enabled={canApprove}
                                variant="primary"
                            />
                            <FinishButton
                                label={kycReviewText.returnDocuments}
                                routeName="admin.kyc.return"
                                borrowerId={borrower.id}
                                enabled={canReturn}
                                variant="danger"
                            />
                        </div>
                    </section>
                )}
            </div>
        </AdminLayout>
    );
}
