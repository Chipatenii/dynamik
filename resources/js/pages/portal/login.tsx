import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SignedOutNote } from '@/components/signed-out-note';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { loginText, type Portal, portalPrefix, portalText } from '@/content/portal';
import { AdminGuestLayout } from '@/layouts/admin-layout';

export default function PortalLogin({ portal }: { portal: Portal }) {
    const prefix = portalPrefix[portal];
    const form = useForm({ email: '', password: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route(`${prefix}.login.store`), {
            onFinish: () => {
                form.reset('password');
            },
        });
    }

    return (
        <AdminGuestLayout title={portalText[portal].loginHeading}>
            <AuthCard heading={portalText[portal].loginHeading}>
                <StatusMessage />
                <SignedOutNote />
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
                    <TextField
                        id="password"
                        name="password"
                        type="password"
                        label={loginText.passwordLabel}
                        value={form.data.password}
                        onChange={(value) => {
                            form.setData('password', value);
                        }}
                        error={form.errors.password}
                        autoComplete="current-password"
                    />
                    <SubmitButton processing={form.processing}>{loginText.button}</SubmitButton>
                </form>
                <Link
                    href={route(`${prefix}.password.request`)}
                    className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark"
                >
                    {loginText.forgotLink}
                </Link>
            </AuthCard>
        </AdminGuestLayout>
    );
}
