import { router, useForm, usePage } from '@inertiajs/react';
import { type SubmitEvent, useState } from 'react';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { verifyText } from '@/content/borrower';
import { useCodeWait } from '@/lib/use-code-wait';

type Props = {
    sentTo: string;
    // A mobile number or an email address. Null when sentTo is the whole sentence.
    recipient: string | null;
    localCode: string | null;
    submitUrl: string;
    resendUrl: string;
    buttonLabel: string;
    // Where to go to enter the code another time, when that is allowed.
    laterUrl?: string | null;
};

// Entering a code, shared by sign-up, login on a new device and adding an email address.
export function CodeEntry({ sentTo, recipient, localCode, submitUrl, resendUrl, buttonLabel, laterUrl = null }: Props) {
    const { waiting } = useCodeWait();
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
                {sentTo}
                {recipient !== null && (
                    <>
                        {' '}
                        <span className="font-bold wrap-anywhere tabular-nums">{recipient}</span>.
                    </>
                )}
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

            <div className="flex flex-wrap gap-4 border-t border-border pt-6">
                <form onSubmit={resend} className="w-full sm:w-auto">
                    <SubmitButton processing={resending} disabled={waiting} variant="secondary">
                        {verifyText.resendButton}
                    </SubmitButton>
                </form>
                {laterUrl !== null && (
                    <ButtonLink href={laterUrl} variant="secondary">
                        {verifyText.laterButton}
                    </ButtonLink>
                )}
            </div>
        </>
    );
}
