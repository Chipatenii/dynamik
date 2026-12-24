import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    phone: string;
    localCode: string | null;
};

export default function VerifyPhone({ phone, localCode }: Props) {
    return (
        <PublicLayout title={verifyText.phoneHeading}>
            <AuthCard heading={verifyText.phoneHeading}>
                <CodeEntry
                    sentTo={verifyText.sentTo}
                    recipient={phone}
                    localCode={localCode}
                    submitUrl={route('borrower.register.verify.store')}
                    resendUrl={route('borrower.register.resend')}
                    buttonLabel={verifyText.confirmPhoneButton}
                />
            </AuthCard>
        </PublicLayout>
    );
}
