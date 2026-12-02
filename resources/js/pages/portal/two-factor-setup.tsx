import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { type Portal, portalPrefix, portalText, twoFactorText } from '@/content/portal';
import { AdminGuestLayout } from '@/layouts/admin-layout';

type Props = {
    portal: Portal;
    // A data address for the QR code image, drawn on the server.
    qrCode: string;
    secret: string;
};

export default function TwoFactorSetup({ portal, qrCode, secret }: Props) {
    const form = useForm({ code: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route(`${portalPrefix[portal]}.two-factor.confirm`), {
            onFinish: () => {
                form.reset('code');
            },
        });
    }

    return (
        <AdminGuestLayout title={twoFactorText.setupHeading}>
            <AuthCard heading={twoFactorText.setupHeading}>
                <p className="text-body text-ink">{portalText[portal].setupIntro}</p>
                <img
                    src={qrCode}
                    alt={portalText[portal].qrAlt}
                    width={192}
                    height={192}
                    className="mx-auto h-auto max-w-full rounded-md border border-border bg-white p-2"
                />
                <div>
                    <p className="text-caption text-ink-muted">{twoFactorText.secretLabel}</p>
                    <p className="mt-1 font-semibold break-all text-ink tabular-nums">{secret}</p>
                </div>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="code"
                        name="code"
                        label={twoFactorText.codeLabel}
                        value={form.data.code}
                        onChange={(value) => {
                            form.setData('code', value);
                        }}
                        error={form.errors.code}
                        autoComplete="one-time-code"
                        inputMode="numeric"
                        maxLength={6}
                    />
                    <SubmitButton processing={form.processing}>{twoFactorText.setupButton}</SubmitButton>
                </form>
            </AuthCard>
        </AdminGuestLayout>
    );
}
