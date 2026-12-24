import { router, useForm, usePage } from '@inertiajs/react';
import { type SubmitEvent, useState } from 'react';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { verifyText } from '@/content/borrower';

type Props = {
    sentTo: string;
    // A mobile number or an email address.
    recipient: string;
    localCode: string | null;
    submitUrl: string;
    resendUrl: string;
    buttonLabel: string;
};

// Entering a code, shared by sign-up, login on a new device and adding an email address.
export function CodeEntry({ sentTo, recipient, localCode, submitUrl, resendUrl, buttonLabel }: Props) {
    const form = useForm({ code: '' });
    const [resending, setResending] = useState(false);
    // Errors for the code come back from both the check and the resend.
    const codeError = usePage().props.errors.code;

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(submitUrl, {
            onError: () => {
                form.reset('code');
            },
        });
    }

    function resend(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        router.post(
            resendUrl,
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setResending(true);
                },
                onFinish: () => {
                    setResending(false);
                },
            },
        );
    }

    return (
        <>
            <StatusMessage />
            <p className="text-body text-ink">
                {sentTo} <span className="font-bold wrap-anywhere tabular-nums">{recipient}</span>.
            </p>

            {localCode !== null && (
                <p className="rounded-md bg-sky-tint p-4 text-body text-ink">
                    {verifyText.localNotice} <span className="font-bold tabular-nums">{localCode}</span>.
                </p>
            )}

            <form onSubmit={submit} noValidate className="space-y-6">
                <TextField
                    id="code"
                    name="code"
                    label={verifyText.codeLabel}
                    value={form.data.code}
                    onChange={(value) => {
                        form.setData('code', value.replace(/\D/g, '').slice(0, 6));
                    }}
                    error={codeError}
                    autoComplete="one-time-code"
                    inputMode="numeric"
                    maxLength={6}
                />
                <SubmitButton processing={form.processing}>{buttonLabel}</SubmitButton>
            </form>

            <form onSubmit={resend} className="border-t border-border pt-6">
                <SubmitButton processing={resending} variant="secondary">
                    {verifyText.resendButton}
                </SubmitButton>
            </form>
        </>
    );
}
