import { router, useForm } from '@inertiajs/react';
import { type SubmitEvent, useState } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { registerText, resetText, verifyText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    loginName: string;
    emailLogin: boolean;
    localCode: string | null;
    passwordMinLength: number;
};

export default function ResetPassword({ loginName, emailLogin, localCode, passwordMinLength }: Props) {
    const form = useForm({ code: '', password: '', password_confirmation: '' });
    const [resending, setResending] = useState(false);

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.password.update'), {
            onError: () => {
                form.reset('code', 'password', 'password_confirmation');
            },
        });
    }

    function resend(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        router.post(
            route('borrower.password.resend'),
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
        <PublicLayout title={resetText.heading}>
            <AuthCard heading={resetText.heading}>
                <StatusMessage />
                <p className="text-body text-ink">
                    {emailLogin ? resetText.sentToAccount : resetText.sentTo}{' '}
                    <span className="font-bold wrap-anywhere tabular-nums">{loginName}</span>.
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
                        label={resetText.codeLabel}
                        value={form.data.code}
                        onChange={(value) => {
                            form.setData('code', value.replace(/\D/g, '').slice(0, 6));
                        }}
                        error={form.errors.code}
                        autoComplete="one-time-code"
                        inputMode="numeric"
                        maxLength={6}
                    />
                    <TextField
                        id="password"
                        name="password"
                        type="password"
                        label={resetText.passwordLabel}
                        value={form.data.password}
                        onChange={(value) => {
                            form.setData('password', value);
                        }}
                        error={form.errors.password}
                        helper={`${registerText.passwordHelperStart} ${String(passwordMinLength)} ${registerText.passwordHelperEnd}`}
                        autoComplete="new-password"
                    />
                    <TextField
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        label={resetText.confirmLabel}
                        value={form.data.password_confirmation}
                        onChange={(value) => {
                            form.setData('password_confirmation', value);
                        }}
                        error={form.errors.password_confirmation}
                        autoComplete="new-password"
                    />
                    <SubmitButton processing={form.processing}>{resetText.button}</SubmitButton>
                </form>

                <form onSubmit={resend} className="border-t border-border pt-6">
                    <SubmitButton processing={resending} variant="secondary">
                        {verifyText.resendButton}
                    </SubmitButton>
                </form>
            </AuthCard>
        </PublicLayout>
    );
}
