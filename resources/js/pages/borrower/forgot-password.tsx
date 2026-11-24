import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { loginText, resetText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

export default function ForgotPassword() {
    const form = useForm({ phone: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.password.email'));
    }

    return (
        <PublicLayout title={resetText.requestHeading}>
            <AuthCard heading={resetText.requestHeading}>
                <StatusMessage />
                <p className="text-body text-ink">{resetText.requestIntro}</p>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="phone"
                        name="phone"
                        type="tel"
                        label={loginText.phoneLabel}
                        value={form.data.phone}
                        onChange={(value) => {
                            form.setData('phone', value);
                        }}
                        error={form.errors.phone}
                        autoComplete="tel"
                        inputMode="tel"
                        maxLength={20}
                    />
                    <SubmitButton processing={form.processing}>{resetText.requestButton}</SubmitButton>
                </form>
            </AuthCard>
        </PublicLayout>
    );
}
