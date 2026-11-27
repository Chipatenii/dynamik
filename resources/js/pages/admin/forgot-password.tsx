import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { staffLoginText, staffPasswordText } from '@/content/admin';
import { AdminGuestLayout } from '@/layouts/admin-layout';

export default function StaffForgotPassword() {
    const form = useForm({ email: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('admin.password.email'));
    }

    return (
        <AdminGuestLayout title={staffPasswordText.requestHeading}>
            <AuthCard heading={staffPasswordText.requestHeading}>
                <StatusMessage />
                <p className="text-body text-ink">{staffPasswordText.requestIntro}</p>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="email"
                        name="email"
                        type="email"
                        label={staffLoginText.emailLabel}
                        value={form.data.email}
                        onChange={(value) => {
                            form.setData('email', value);
                        }}
                        error={form.errors.email}
                        autoComplete="username"
                    />
                    <SubmitButton processing={form.processing}>{staffPasswordText.requestButton}</SubmitButton>
                </form>
                <Link
                    href={route('admin.login')}
                    className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark"
                >
                    {staffPasswordText.backToLogin}
                </Link>
            </AuthCard>
        </AdminGuestLayout>
    );
}
