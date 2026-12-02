import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { loginText, passwordText, type Portal, portalPrefix, portalText } from '@/content/portal';
import { AdminGuestLayout } from '@/layouts/admin-layout';

export default function PortalForgotPassword({ portal }: { portal: Portal }) {
    const prefix = portalPrefix[portal];
    const form = useForm({ email: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route(`${prefix}.password.email`));
    }

    return (
        <AdminGuestLayout title={passwordText.requestHeading}>
            <AuthCard heading={passwordText.requestHeading}>
                <StatusMessage />
                <p className="text-body text-ink">{portalText[portal].requestIntro}</p>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="email"
                        name="email"
                        type="email"
                        label={loginText.emailLabel}
                        value={form.data.email}
                        onChange={(value) => {
                            form.setData('email', value);
                        }}
                        error={form.errors.email}
                        autoComplete="username"
                    />
                    <SubmitButton processing={form.processing}>{passwordText.requestButton}</SubmitButton>
                </form>
                <Link
                    href={route(`${prefix}.login`)}
                    className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark"
                >
                    {portalText[portal].backToLogin}
                </Link>
            </AuthCard>
        </AdminGuestLayout>
    );
}
