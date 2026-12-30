import { Link, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type SubmitEvent, useId, useState } from 'react';
import { type Confirmation, useConfirm } from '@/components/confirm-dialog';
import { StatusMessage } from '@/components/form/status-message';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { ListMessage } from '@/components/page-heading';
import { StatusBadge } from '@/components/status-badge';
import { ReasonForm } from '@/components/admin/reason-form';
import { accountsText, adminConfirmText, advancesText, kycReviewText } from '@/content/admin';
import { documentsText, kycStatusText } from '@/content/kyc';
import AdminLayout from '@/layouts/admin-layout';
import {
    type AccountStatus,
    accountStatusTone,
    type DocumentType,
    type KycStatus,
    kycStatusTone,
    type ReviewStatus,
    reviewStatusTone,
} from '@/types/kyc';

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
        accountStatus: AccountStatus;
        accountReason: string | null;
        employer: string | null;
        employeeNumber: string | null;
    };
    canReview: boolean;
    waitsForLoanOfficer: boolean;
    canApprove: boolean;
    canReturn: boolean;
    canRejectAccount: boolean;
    canSuspend: boolean;
    canMarkLeft: boolean;
    canUndoLeft: boolean;
    canReinstate: boolean;
    types: { type: DocumentType; documents: ReviewDocument[] }[];
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';
const secondaryButton = `inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border py-2 text-center sm:w-auto border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark ${focusRing}`;
const dangerButton = `inline-flex min-h-11 w-full items-center justify-center rounded-md border py-2 text-center sm:w-auto border-danger bg-white px-4 text-body text-danger disabled:cursor-not-allowed disabled:border-border disabled:text-ink-muted ${focusRing}`;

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
        </FormActions>
    );
}

function FinishButton({
    label,
    routeName,
    borrowerId,
    enabled,
    variant,
    confirmation,
}: {
    label: string;
    routeName: string;
    borrowerId: number;
    enabled: boolean;
    variant: 'primary' | 'danger';
    confirmation: Omit<Confirmation, 'button' | 'variant'>;
}) {
    const form = useForm({});
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                ask({ ...confirmation, button: label, variant }, () => {
                    form.post(route(routeName, borrowerId));
                });
            }}
        >
            <SubmitButton processing={form.processing} disabled={!enabled} variant={variant}>
                {label}
            </SubmitButton>
            {dialog}
        </form>
    );
}

// An account action that needs a reason the borrower will see (SYSTEM_DESIGN.md section 6.1).
function ReasonAction({
    label,
    intro,
    saveLabel,
    action,
    confirmation,
}: {
    label: string;
    intro?: string;
    saveLabel: string;
    action: string;
    confirmation: Omit<Confirmation, 'button' | 'variant'>;
}) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const { ask, dialog } = useConfirm();

    if (!open) {
        return (
            <div className="space-y-2">
                {intro !== undefined && <p className="text-body text-ink">{intro}</p>}
                <button
                    type="button"
                    onClick={() => {
                        setOpen(true);
                    }}
                    className={dangerButton}
                >
                    {label}
                </button>
            </div>
        );
    }

    return (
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
            <label htmlFor={`${id}-reason`} className="block text-body text-ink">
                {accountsText.reasonFieldLabel}
            </label>
            <textarea
                id={`${id}-reason`}
                name="reason"
                rows={3}
                maxLength={500}
                value={form.data.reason}
                onChange={(event) => {
                    form.setData('reason', event.target.value);
                }}
                aria-invalid={form.errors.reason !== undefined}
                aria-describedby={form.errors.reason === undefined ? undefined : `${id}-error`}
                className={`block w-full rounded-sm border bg-white p-3 text-body text-ink ${focusRing} ${form.errors.reason === undefined ? 'border-border' : 'border-danger'}`}
            />
            {form.errors.reason !== undefined && (
                <p id={`${id}-error`} className="text-caption text-danger">
                    {form.errors.reason}
                </p>
            )}
            <FormActions>
                <SubmitButton processing={form.processing} variant="danger">
                    {saveLabel}
                </SubmitButton>
                <button
                    type="button"
                    onClick={() => {
                        setOpen(false);
                    }}
                    className={secondaryButton}
                >
                    {accountsText.cancel}
                </button>
            </FormActions>
            {dialog}
        </form>
    );
}

function ReinstateButton({ borrowerId, name }: { borrowerId: number; name: string }) {
    const form = useForm({});
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                ask({ action: adminConfirmText.reinstateAccount, name, button: accountsText.reinstate }, () => {
                    form.post(route('admin.accounts.reinstate', borrowerId), { preserveScroll: true });
                });
            }}
        >
            <SubmitButton processing={form.processing}>{accountsText.reinstate}</SubmitButton>
            {dialog}
        </form>
    );
}

// KYC review of one borrower (PHASES.md P1-08).
export default function KycReview({
    borrower,
    canReview,
    waitsForLoanOfficer,
    canApprove,
    canReturn,
    canRejectAccount,
    canSuspend,
    canMarkLeft,
    canUndoLeft,
    canReinstate,
    types,
}: Props) {
    const { errors } = usePage().props;

    return (
        <AdminLayout title={borrower.name}>
            <div className="max-w-4xl space-y-6">
                <Link
                    href={route('admin.kyc.index')}
                    className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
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
                {waitsForLoanOfficer && <ListMessage>{kycReviewText.viewOnly}</ListMessage>}

                <dl className="grid gap-4 rounded-lg border border-border bg-white p-4 md:grid-cols-3 md:p-6">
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
                    <div>
                        <dt className="text-caption text-ink-muted">{accountsText.employerLabel}</dt>
                        <dd className="text-body text-ink">{borrower.employer}</dd>
                    </div>
                    <div>
                        <dt className="text-caption text-ink-muted">{accountsText.employeeNumberLabel}</dt>
                        <dd className="text-body text-ink">{borrower.employeeNumber}</dd>
                    </div>
                    <div>
                        <dt className="text-caption text-ink-muted">{accountsText.accountLabel}</dt>
                        <dd>
                            <StatusBadge tone={accountStatusTone[borrower.accountStatus]}>
                                {accountsText.status[borrower.accountStatus]}
                            </StatusBadge>
                        </dd>
                    </div>
                    {borrower.accountReason !== null && (
                        <div className="md:col-span-3">
                            <dt className="text-caption text-ink-muted">{accountsText.reasonLabel}</dt>
                            <dd className="text-body text-ink">{borrower.accountReason}</dd>
                        </div>
                    )}
                </dl>

                {types.map((group) => (
                    <section
                        key={group.type}
                        aria-labelledby={`review-${group.type}`}
                        className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6"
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
                    <section className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
                        <p className="text-body text-ink">{kycReviewText.finishIntro}</p>
                        <FormActions>
                            <FinishButton
                                label={kycReviewText.approve}
                                routeName="admin.kyc.approve"
                                borrowerId={borrower.id}
                                enabled={canApprove}
                                variant="primary"
                                confirmation={{ action: adminConfirmText.approveDocuments, name: borrower.name }}
                            />
                            <FinishButton
                                label={kycReviewText.returnDocuments}
                                routeName="admin.kyc.return"
                                borrowerId={borrower.id}
                                enabled={canReturn}
                                variant="danger"
                                confirmation={{ action: adminConfirmText.returnDocuments, name: borrower.name }}
                            />
                        </FormActions>
                    </section>
                )}
                {(canRejectAccount || canSuspend || canMarkLeft || canUndoLeft || canReinstate) && (
                    <section className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
                        {canRejectAccount && (
                            <ReasonAction
                                label={accountsText.rejectAccount}
                                intro={accountsText.rejectIntro}
                                saveLabel={accountsText.saveReject}
                                action={route('admin.accounts.reject', borrower.id)}
                                confirmation={{
                                    action: adminConfirmText.rejectAccount,
                                    name: borrower.name,
                                    final: true,
                                }}
                            />
                        )}
                        {canSuspend && (
                            <ReasonAction
                                label={accountsText.suspend}
                                saveLabel={accountsText.saveSuspend}
                                action={route('admin.accounts.suspend', borrower.id)}
                                confirmation={{ action: adminConfirmText.suspendAccount, name: borrower.name }}
                            />
                        )}
                        {canMarkLeft && (
                            <ReasonForm
                                label={accountsText.markLeft}
                                fieldLabel={accountsText.reasonFieldLabel}
                                cancelLabel={advancesText.cancel}
                                action={route('admin.accounts.left', borrower.id)}
                                confirmation={{ action: adminConfirmText.markLeft, name: borrower.name }}
                            />
                        )}
                        {canUndoLeft && (
                            <ReasonForm
                                label={accountsText.undoLeft}
                                fieldLabel={accountsText.undoLeftReasonLabel}
                                cancelLabel={advancesText.cancel}
                                action={route('admin.accounts.undo-left', borrower.id)}
                                confirmation={{ action: adminConfirmText.undoLeft, name: borrower.name }}
                            />
                        )}
                        {canReinstate && <ReinstateButton borrowerId={borrower.id} name={borrower.name} />}
                    </section>
                )}
            </div>
        </AdminLayout>
    );
}
