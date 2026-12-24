import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { FigureList } from '@/components/figure-list';
import { FileField } from '@/components/form/file-field';
import { SubmitButton } from '@/components/form/submit-button';
import { employerPaymentText } from '@/content/employer';
import { documentsText } from '@/content/kyc';

export type PaydayPayment = {
    owed: string;
    credit: string | null;
    canUpload: boolean;
    payBy: string;
    // Uploaded and not yet recorded by Dynamik.
    proofUploadedOn: string | null;
    received: { id: number; receivedOn: string | null; amount: string | null }[];
};

// Shown while a late payment stops the staff from applying (PHASES.md P2-E5).
export function OnHoldNotice() {
    return (
        <p role="status" className="rounded-md border border-danger bg-white p-4 text-body text-ink">
            {employerPaymentText.onHold}
        </p>
    );
}

// What the employer still owes for one payday, and the proof of their payment (PHASES.md P2-E3).
export function PaymentSection({
    scheduleId,
    payment,
    maxFileMegabytes,
}: {
    scheduleId: number;
    payment: PaydayPayment;
    maxFileMegabytes: number;
}) {
    // A new key empties the file input after an upload.
    const [inputKey, setInputKey] = useState(0);
    const form = useForm<{ proof: File | null }>({ proof: null });

    if (!payment.canUpload && payment.received.length === 0 && payment.credit === null) {
        return null;
    }

    return (
        <div className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
            <h4 className="text-body font-semibold text-ink">{employerPaymentText.heading}</h4>
            <FigureList
                rows={[
                    ...payment.received.map((row): [string, string | null] => [
                        `${employerPaymentText.receivedOn} ${row.receivedOn ?? ''}`,
                        row.amount,
                    ]),
                    [employerPaymentText.owedLabel, payment.owed],
                    [employerPaymentText.creditLabel, payment.credit],
                ]}
            />
            {payment.canUpload && (
                <>
                    <p className="text-body text-ink">{employerPaymentText.payBy.replace('{date}', payment.payBy)}</p>
                    {payment.proofUploadedOn !== null && (
                        <p className="text-body text-ink">
                            {employerPaymentText.proofWaiting.replace('{date}', payment.proofUploadedOn)}
                        </p>
                    )}
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(route('employer.deductions.proof', scheduleId), {
                                forceFormData: true,
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.reset();
                                    setInputKey((key) => key + 1);
                                },
                            });
                        }}
                        noValidate
                        className="space-y-4"
                    >
                        <FileField
                            key={inputKey}
                            id={`proof-${String(scheduleId)}`}
                            name="proof"
                            label={employerPaymentText.proofLabel}
                            onChange={(file) => {
                                form.setData('proof', file);
                            }}
                            error={form.errors.proof}
                            helper={`${documentsText.fileHelperStart} ${String(maxFileMegabytes)} ${documentsText.fileHelperEnd}`}
                        />
                        <SubmitButton processing={form.processing} variant="secondary">
                            {payment.proofUploadedOn === null
                                ? employerPaymentText.uploadButton
                                : employerPaymentText.replaceButton}
                        </SubmitButton>
                    </form>
                </>
            )}
        </div>
    );
}
