import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { passwordText, type Portal, portalPrefix } from '@/content/portal';
import { AdminGuestLayout } from '@/layouts/admin-layout';

type Props = {
    portal: Portal;
    token: string;
    email: string;
    passwordMinLength: number;
};

export default function PortalResetPassword({ portal, token, email, passwordMinLength }: Props) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route(`${portalPrefix[portal]}.password.update`), {
            onError: () => {
                form.reset('password', 'password_confirmation');
            },
        });
    }

    return (
        <AdminGuestLayout title={passwordText.resetHeading}>
            <AuthCard heading={passwordText.resetHeading}>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="password"
                        name="password"
                        type="password"
                        label={passwordText.passwordLabel}
                        value={form.data.password}
                        onChange={(value) => {
                            form.setData('password', value);
                        }}
                        error={form.errors.password ?? form.errors.email ?? form.errors.token}
                        helper={`${passwordText.passwordHelperStart} ${String(passwordMinLength)} ${passwordText.passwordHelperEnd}`}
                        autoComplete="new-password"
                    />
                    <TextField
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        label={passwordText.confirmLabel}
                        value={form.data.password_confirmation}
                        onChange={(value) => {
                            form.setData('password_confirmation', value);
                        }}
                        autoComplete="new-password"
                    />
                    <SubmitButton processing={form.processing}>{passwordText.resetButton}</SubmitButton>
                </form>
            </AuthCard>
        </AdminGuestLayout>
    );
}
