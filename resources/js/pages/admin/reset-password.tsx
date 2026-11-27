import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { staffPasswordText } from '@/content/admin';
import { AdminGuestLayout } from '@/layouts/admin-layout';

type Props = {
    token: string;
    email: string;
    passwordMinLength: number;
};

export default function StaffResetPassword({ token, email, passwordMinLength }: Props) {
    const form = useForm({ token, email, password: '', password_confirmation: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('admin.password.update'), {
            onError: () => {
                form.reset('password', 'password_confirmation');
            },
        });
    }

    return (
        <AdminGuestLayout title={staffPasswordText.resetHeading}>
            <AuthCard heading={staffPasswordText.resetHeading}>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="password"
                        name="password"
                        type="password"
                        label={staffPasswordText.passwordLabel}
                        value={form.data.password}
                        onChange={(value) => {
                            form.setData('password', value);
                        }}
                        error={form.errors.password ?? form.errors.email ?? form.errors.token}
                        helper={`${staffPasswordText.passwordHelperStart} ${String(passwordMinLength)} ${staffPasswordText.passwordHelperEnd}`}
                        autoComplete="new-password"
                    />
                    <TextField
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        label={staffPasswordText.confirmLabel}
                        value={form.data.password_confirmation}
                        onChange={(value) => {
                            form.setData('password_confirmation', value);
                        }}
                        autoComplete="new-password"
                    />
                    <SubmitButton processing={form.processing}>{staffPasswordText.resetButton}</SubmitButton>
                </form>
            </AuthCard>
        </AdminGuestLayout>
    );
}
