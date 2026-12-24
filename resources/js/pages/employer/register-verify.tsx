import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    phone: string;
    localCode: string | null;
};

// The applicant confirms their mobile number before the account exists (PHASES.md P1-D1).
export default function EmployerRegisterVerify({ phone, localCode }: Props) {
    return (
        <PublicLayout title={verifyText.phoneHeading}>
            <AuthCard heading={verifyText.phoneHeading}>
                <CodeEntry
                    sentTo={verifyText.sentTo}
                    recipient={phone}
                    localCode={localCode}
                    submitUrl={route('employer.register.verify.store')}
                    resendUrl={route('employer.register.resend')}
                    buttonLabel={verifyText.confirmPhoneButton}
                />
            </AuthCard>
        </PublicLayout>
    );
}
