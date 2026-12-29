import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SignedOutNote } from '@/components/signed-out-note';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { loginText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

const linkStyle =
    'inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

export default function Login({ emailLogin }: { emailLogin: boolean }) {
    const form = useForm({ phone: '', password: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.login.store'), {
            onFinish: () => {
                form.reset('password');
            },
        });
    }

    return (
        <PublicLayout title={loginText.heading}>
            <AuthCard heading={loginText.heading}>
                <StatusMessage />
                <SignedOutNote />
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="phone"
                        name="phone"
                        type={emailLogin ? 'text' : 'tel'}
                        label={emailLogin ? loginText.loginIdLabel : loginText.phoneLabel}
                        placeholder={emailLogin ? loginText.loginIdPlaceholder : undefined}
                        value={form.data.phone}
                        onChange={(value) => {
                            form.setData('phone', value);
                        }}
                        error={form.errors.phone}
                        autoComplete={emailLogin ? 'username' : 'tel'}
                        inputMode={emailLogin ? 'email' : 'tel'}
                        maxLength={emailLogin ? 255 : 20}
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
                <div className="space-y-2 border-t border-border pt-6 text-body text-ink">
                    <p>
                        <Link href={route('borrower.password.request')} className={linkStyle}>
                            {loginText.forgotLink}
                        </Link>
                    </p>
                    <p>
                        {loginText.noAccount}{' '}
                        <Link href={route('borrower.register')} className={linkStyle}>
                            {loginText.registerLink}
                        </Link>
                    </p>
                </div>
            </AuthCard>
        </PublicLayout>
    );
}
