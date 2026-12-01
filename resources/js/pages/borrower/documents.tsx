import { router, useForm } from '@inertiajs/react';
import { Download, FileText, LoaderCircle, Trash2 } from 'lucide-react';
import { type SubmitEvent, useId, useState } from 'react';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { PageSection } from '@/components/page-section';
import { StatusBadge } from '@/components/status-badge';
import { documentsText, kycStatusText } from '@/content/kyc';
import BorrowerLayout from '@/layouts/borrower-layout';
import { type DocumentType, type KycStatus, kycStatusTone, type ReviewStatus, reviewStatusTone } from '@/types/kyc';

type UploadedDocument = {
    id: number;
    reviewStatus: ReviewStatus;
    rejectionReason: string | null;
    uploadedOn: string | null;
    url: string;
    canRemove: boolean;
};

type DocumentGroup = {
    type: DocumentType;
    max: number;
    complete: boolean;
    canUpload: boolean;
    documents: UploadedDocument[];
};

type Props = {
    kycStatus: KycStatus;
    canChange: boolean;
    maxFileMegabytes: number;
    types: DocumentGroup[];
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function UploadForm({ type, maxFileMegabytes }: { type: DocumentType; maxFileMegabytes: number }) {
    const id = useId();
    // A new key empties the file input after an upload.
    const [inputKey, setInputKey] = useState(0);
    const form = useForm<{ type: DocumentType; file: File | null }>({ type, file: null });
    const error = form.errors.file ?? form.errors.type;

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.documents.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset('file');
                setInputKey((key) => key + 1);
            },
        });
    }

    return (
        <form onSubmit={submit} noValidate className="mt-6 space-y-4 border-t border-border pt-6">
            <div>
                <label htmlFor={`${id}-file`} className="block text-body text-ink">
                    {documentsText.fileLabel}
                </label>
                <input
                    key={inputKey}
                    id={`${id}-file`}
                    name="file"
                    type="file"
                    accept="application/pdf,image/jpeg,image/png"
                    onChange={(event) => {
                        form.setData('file', event.target.files?.[0] ?? null);
                    }}
                    aria-invalid={error !== undefined}
                    aria-describedby={`${id}-helper${error === undefined ? '' : ` ${id}-error`}`}
                    className={`mt-2 block w-full rounded-sm border bg-white p-2 text-body text-ink file:mr-4 file:min-h-10 file:rounded-sm file:border-0 file:bg-emerald-tint file:px-4 file:text-body file:text-ink ${focusRing} ${
                        error === undefined ? 'border-border' : 'border-danger'
                    }`}
                />
                <p id={`${id}-helper`} className="mt-2 text-caption text-ink-muted">
                    {`${documentsText.fileHelperStart} ${String(maxFileMegabytes)} ${documentsText.fileHelperEnd}`}
                </p>
                {error !== undefined && (
                    <p id={`${id}-error`} className="mt-2 text-caption text-danger">
                        {error}
                    </p>
                )}
            </div>
            <SubmitButton processing={form.processing} variant="secondary">
                {documentsText.types[type].button}
            </SubmitButton>
        </form>
    );
}

function RemoveButton({ documentId }: { documentId: number }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);

    return (
        <div>
            <button
                type="button"
                disabled={processing}
                aria-busy={processing}
                onClick={() => {
                    router.delete(route('borrower.documents.destroy', documentId), {
                        preserveScroll: true,
                        onStart: () => {
                            setProcessing(true);
                        },
                        onError: (errors) => {
                            setError(errors.file);
                        },
                        onFinish: () => {
                            setProcessing(false);
                        },
                    });
                }}
                className={`relative inline-flex min-h-11 items-center gap-2 rounded-md border border-danger bg-white px-4 text-body text-danger disabled:cursor-not-allowed disabled:border-border disabled:text-ink-muted ${focusRing}`}
            >
                <span className={`inline-flex items-center gap-2 ${processing ? 'opacity-0' : ''}`}>
                    <Trash2 aria-hidden="true" className="size-4" />
                    {documentsText.remove}
                </span>
                {processing && (
                    <LoaderCircle aria-hidden="true" className="absolute inset-x-0 mx-auto size-5 animate-spin" />
                )}
            </button>
            {error !== undefined && <p className="mt-2 text-caption text-danger">{error}</p>}
        </div>
    );
}

function DocumentRow({ document, number }: { document: UploadedDocument; number: number }) {
    return (
        <li className="space-y-3 rounded-md border border-border p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="inline-flex items-center gap-2 text-body text-ink">
                    <FileText aria-hidden="true" className="size-4 shrink-0 text-ink-muted" />
                    {`${documentsText.fileNumber} ${String(number)}`}
                </p>
                <StatusBadge tone={reviewStatusTone[document.reviewStatus]}>
                    {documentsText.review[document.reviewStatus]}
                </StatusBadge>
            </div>
            {document.uploadedOn !== null && (
                <p className="text-caption text-ink-muted">{`${documentsText.uploadedOn} ${document.uploadedOn}`}</p>
            )}
            {document.rejectionReason !== null && (
                <p className="text-body wrap-anywhere text-ink">
                    <span className="font-semibold">{documentsText.reasonLabel}</span> {document.rejectionReason}
                </p>
            )}
            <div className="flex flex-wrap gap-3">
                {/* A plain link, so the browser downloads the file. The signed address expires after a few minutes. */}
                <a
                    href={document.url}
                    className={`inline-flex min-h-11 items-center gap-2 rounded-md border border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark ${focusRing}`}
                >
                    <Download aria-hidden="true" className="size-4" />
                    {documentsText.download}
                </a>
                {document.canRemove && <RemoveButton documentId={document.id} />}
            </div>
        </li>
    );
}

// KYC documents captured once at registration (PHASES.md P1-06).
export default function Documents({ kycStatus, canChange, maxFileMegabytes, types }: Props) {
    return (
        <BorrowerLayout title={documentsText.heading}>
            <PageSection tone="surface">
                <div className="mx-auto max-w-3xl space-y-6">
                    <h1 className="text-page-title text-ink">{documentsText.heading}</h1>
                    <p className="text-body text-ink">{documentsText.intro}</p>
                    <StatusMessage />

                    <div className="space-y-3 rounded-lg border border-border bg-white p-4 sm:p-6">
                        <StatusBadge tone={kycStatusTone[kycStatus]}>{kycStatusText.label[kycStatus]}</StatusBadge>
                        <p className="text-body text-ink">{kycStatusText.message[kycStatus]}</p>
                        {canChange && <p className="text-caption text-ink-muted">{documentsText.finishLater}</p>}
                    </div>

                    {types.map((group) => (
                        <section
                            key={group.type}
                            aria-labelledby={`documents-${group.type}`}
                            className="rounded-lg border border-border bg-white p-4 sm:p-6"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 id={`documents-${group.type}`} className="text-card-heading text-ink">
                                    {documentsText.types[group.type].heading}
                                </h2>
                                <StatusBadge tone={group.complete ? 'success' : 'neutral'}>
                                    {group.complete ? documentsText.complete : documentsText.needed}
                                </StatusBadge>
                            </div>
                            <p className="mt-2 text-body text-ink-muted">{documentsText.types[group.type].helper}</p>

                            {group.documents.length > 0 && (
                                <ul className="mt-4 space-y-3">
                                    {group.documents.map((document, index) => (
                                        <DocumentRow key={document.id} document={document} number={index + 1} />
                                    ))}
                                </ul>
                            )}

                            {group.canUpload && <UploadForm type={group.type} maxFileMegabytes={maxFileMegabytes} />}
                        </section>
                    ))}
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
