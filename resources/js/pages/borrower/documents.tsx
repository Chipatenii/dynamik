import { DocumentRow, type UploadedDocument, UploadForm } from '@/components/documents/document-files';
import { StatusMessage } from '@/components/form/status-message';
import { PageSection } from '@/components/page-section';
import { StatusBadge } from '@/components/status-badge';
import { documentsText, kycStatusText } from '@/content/kyc';
import BorrowerLayout from '@/layouts/borrower-layout';
import { type DocumentType, type KycStatus, kycStatusTone } from '@/types/kyc';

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
                                        <DocumentRow
                                            key={document.id}
                                            document={document}
                                            number={index + 1}
                                            removeUrl={route('borrower.documents.destroy', document.id)}
                                        />
                                    ))}
                                </ul>
                            )}

                            {group.canUpload && (
                                <UploadForm
                                    type={group.type}
                                    uploadUrl={route('borrower.documents.store')}
                                    buttonLabel={documentsText.types[group.type].button}
                                    maxFileMegabytes={maxFileMegabytes}
                                />
                            )}
                        </section>
                    ))}
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
