import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { registerText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

export default function Register({ passwordMinLength }: { passwordMinLength: number }) {
    const form = useForm({
        name: '',
        nrc: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.register.store'), {
            onError: () => {
                form.reset('password', 'password_confirmation');
            },
        });
    }

    return (
        <PublicLayout title={registerText.heading}>
            <AuthCard heading={registerText.heading}>
                <StatusMessage />
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="name"
                        name="name"
                        label={registerText.nameLabel}
                        value={form.data.name}
                        onChange={(value) => {
                            form.setData('name', value);
                        }}
                        error={form.errors.name}
                        autoComplete="name"
                    />
                    <TextField
                        id="nrc"
                        name="nrc"
                        label={registerText.nrcLabel}
                        value={form.data.nrc}
                        onChange={(value) => {
                            form.setData('nrc', value);
                        }}
                        error={form.errors.nrc}
                        helper={registerText.nrcHelper}
                        autoComplete="off"
                        maxLength={20}
                    />
                    <TextField
                        id="phone"
                        name="phone"
                        type="tel"
                        label={registerText.phoneLabel}
                        value={form.data.phone}
                        onChange={(value) => {
                            form.setData('phone', value);
                        }}
                        error={form.errors.phone}
                        helper={registerText.phoneHelper}
                        autoComplete="tel"
                        inputMode="tel"
                        maxLength={20}
                    />
                    <TextField
                        id="password"
                        name="password"
                        type="password"
                        label={registerText.passwordLabel}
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
                        label={registerText.confirmLabel}
                        value={form.data.password_confirmation}
                        onChange={(value) => {
                            form.setData('password_confirmation', value);
                        }}
                        error={form.errors.password_confirmation}
                        autoComplete="new-password"
                    />
                    <SubmitButton processing={form.processing}>{registerText.button}</SubmitButton>
                </form>
                <p className="border-t border-border pt-6 text-body text-ink">
                    {registerText.haveAccount}{' '}
                    <Link
                        href={route('borrower.login')}
                        className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        {registerText.loginLink}
                    </Link>
                </p>
            </AuthCard>
        </PublicLayout>
    );
}
