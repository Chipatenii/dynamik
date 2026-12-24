import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { addEmailText, registerText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';

// For accounts made before sign-up asked for an email address (PHASES.md P1-R5).
export default function AddEmail() {
    const form = useForm({ email: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.email.store'));
    }

    return (
        <BorrowerLayout title={addEmailText.heading}>
            <AuthCard heading={addEmailText.heading}>
                <StatusMessage />
                <p className="text-body text-ink">{addEmailText.intro}</p>
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="email"
                        name="email"
                        type="email"
                        label={registerText.emailLabel}
                        value={form.data.email}
                        onChange={(value) => {
                            form.setData('email', value);
                        }}
                        error={form.errors.email}
                        helper={registerText.emailHelper}
                        autoComplete="email"
                        inputMode="email"
                        maxLength={255}
                    />
                    <SubmitButton processing={form.processing}>{addEmailText.button}</SubmitButton>
                </form>
            </AuthCard>
        </BorrowerLayout>
    );
}
