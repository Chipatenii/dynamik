import { useForm } from '@inertiajs/react';
import { type SubmitEvent, useState } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { type Portal, portalPrefix, twoFactorText } from '@/content/portal';
import { AdminGuestLayout } from '@/layouts/admin-layout';

export default function TwoFactorChallenge({ portal }: { portal: Portal }) {
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '', recovery: false });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({ ...data, recovery }));
        form.post(route(`${portalPrefix[portal]}.two-factor.verify`), {
            onFinish: () => {
                form.reset('code');
            },
        });
    }

    return (
        <AdminGuestLayout title={twoFactorText.challengeHeading}>
            <AuthCard heading={twoFactorText.challengeHeading}>
                <StatusMessage />
                <p className="text-body text-ink">
                    {recovery ? twoFactorText.recoveryIntro : twoFactorText.challengeIntro}
                </p>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="code"
                        name="code"
                        label={recovery ? twoFactorText.recoveryLabel : twoFactorText.codeLabel}
                        value={form.data.code}
                        onChange={(value) => {
                            form.setData('code', value);
                        }}
                        error={form.errors.code}
                        autoComplete="one-time-code"
                        inputMode={recovery ? 'text' : 'numeric'}
                        maxLength={20}
                    />
                    <SubmitButton processing={form.processing}>{twoFactorText.challengeButton}</SubmitButton>
                </form>
                <button
                    type="button"
                    onClick={() => {
                        setRecovery(!recovery);
                        form.reset('code');
                        form.clearErrors();
                    }}
                    className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                >
                    {recovery ? twoFactorText.useApp : twoFactorText.useRecovery}
                </button>
            </AuthCard>
        </AdminGuestLayout>
    );
}
