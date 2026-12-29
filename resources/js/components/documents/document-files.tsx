import { router, useForm } from '@inertiajs/react';
import { Download, FileText, LoaderCircle, Trash2 } from 'lucide-react';
import { type SubmitEvent, useId, useState } from 'react';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { StatusBadge } from '@/components/status-badge';
import { documentsText } from '@/content/kyc';
import { type ReviewStatus, reviewStatusTone } from '@/types/kyc';

export type UploadedDocument = {
    id: number;
    reviewStatus: ReviewStatus;
    rejectionReason: string | null;
    uploadedOn: string | null;
    url: string;
    canRemove: boolean;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// Uploading one file of a document type, shared by borrower KYC (P1-06), employer applications
// (P1-D3) and advance applications (P2-19). The server checks the type, size and contents again.
export function UploadForm({
    type,
    uploadUrl,
    buttonLabel,
    maxFileMegabytes,
    missing,
}: {
    type: string;
    uploadUrl: string;
    buttonLabel: string;
    maxFileMegabytes: number;
    // Set when something was refused because this document is not here yet.
    missing?: string | undefined;
}) {
    const id = useId();
    // A new key empties the file input after an upload.
    const [inputKey, setInputKey] = useState(0);
    const form = useForm<{ type: string; file: File | null }>({ type, file: null });
    const error = form.errors.file ?? form.errors.type ?? missing;

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(uploadUrl, {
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
                    className={`mt-2 block w-full min-w-0 rounded-sm border bg-white p-2 text-body text-ink file:mr-4 file:min-h-11 file:rounded-sm file:border-0 file:bg-emerald-tint file:px-4 file:text-body file:text-ink ${focusRing} ${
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
                {buttonLabel}
            </SubmitButton>
        </form>
    );
}

function RemoveButton({ removeUrl }: { removeUrl: string }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);

    return (
        <div>
            <button
                type="button"
                disabled={processing}
                aria-busy={processing}
                onClick={() => {
                    router.delete(removeUrl, {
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
                className={`relative inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border border-danger bg-white px-4 py-2 text-center text-body text-danger disabled:cursor-not-allowed disabled:border-border disabled:text-ink-muted sm:w-auto ${focusRing}`}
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

// A file waiting to go in with an application (P2-19). Nobody reviews it on its own, so it has
// no badge. The borrower keeps it or removes it.
export function WaitingFileRow({
    number,
    uploadedOn,
    removeUrl,
}: {
    number: number;
    uploadedOn: string | null;
    removeUrl: string;
}) {
    return (
        <li className="space-y-3 rounded-md border border-border p-4">
            <p className="flex items-center gap-2 text-body text-ink">
                <FileText aria-hidden="true" className="size-4 shrink-0 text-ink-muted" />
                {`${documentsText.fileNumber} ${String(number)}`}
            </p>
            {uploadedOn !== null && (
                <p className="text-caption text-ink-muted">{`${documentsText.uploadedOn} ${uploadedOn}`}</p>
            )}
            <RemoveButton removeUrl={removeUrl} />
        </li>
    );
}

export function DocumentRow({
    document,
    number,
    removeUrl,
}: {
    document: UploadedDocument;
    number: number;
    removeUrl: string;
}) {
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
            <FormActions>
                {/* A plain link, so the browser downloads the file. The signed address expires after a few minutes. */}
                <a
                    href={document.url}
                    className={`inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border border-emerald bg-white px-4 py-2 text-center text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark sm:w-auto ${focusRing}`}
                >
                    <Download aria-hidden="true" className="size-4" />
                    {documentsText.download}
                </a>
                {document.canRemove && <RemoveButton removeUrl={removeUrl} />}
            </FormActions>
        </li>
    );
}
