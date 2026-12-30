import { useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { addEmailText, registerText, verifyText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';

type Props = {
    phone: string;
    laterUrl: string;
};

// Confirming the mobile number after sign-up, or correcting it (PHASES.md P1-R5).
export default function ConfirmPhone({ phone, laterUrl }: Props) {
    const form = useForm({ phone });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('borrower.phone.store'));
    }

    return (
        <BorrowerLayout title={verifyText.phoneHeading}>
            <AuthCard heading={verifyText.phoneHeading}>
                <StatusMessage />
                <p className="text-body text-ink">{verifyText.whyConfirmPhone}</p>
                <form onSubmit={submit} noValidate className="space-y-6">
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
                    <div className="flex flex-wrap gap-4">
                        <SubmitButton processing={form.processing}>{addEmailText.button}</SubmitButton>
                        <ButtonLink href={laterUrl} variant="secondary">
                            {verifyText.laterButton}
                        </ButtonLink>
                    </div>
                </form>
            </AuthCard>
        </BorrowerLayout>
    );
}
