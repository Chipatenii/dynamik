import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { staffLoginText } from '@/content/admin';
import { AdminGuestLayout } from '@/layouts/admin-layout';

export default function StaffLogin() {
    const form = useForm({ email: '', password: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('admin.login.store'), {
            onFinish: () => {
                form.reset('password');
            },
        });
    }

    return (
        <AdminGuestLayout title={staffLoginText.heading}>
            <AuthCard heading={staffLoginText.heading}>
                <StatusMessage />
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
                    <TextField
                        id="password"
                        name="password"
                        type="password"
                        label={staffLoginText.passwordLabel}
                        value={form.data.password}
                        onChange={(value) => {
                            form.setData('password', value);
                        }}
                        error={form.errors.password}
                        autoComplete="current-password"
                    />
                    <SubmitButton processing={form.processing}>{staffLoginText.button}</SubmitButton>
                </form>
                <Link
                    href={route('admin.password.request')}
                    className="inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark"
                >
                    {staffLoginText.forgotLink}
                </Link>
            </AuthCard>
        </AdminGuestLayout>
    );
}
