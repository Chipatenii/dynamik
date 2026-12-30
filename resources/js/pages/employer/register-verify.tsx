import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import { applicantCodeText } from '@/content/employer-application';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    phone: string;
    emailSent: boolean;
    smsSent: boolean;
    localCode: string | null;
};

// The applicant enters the code from the email or the SMS before the account exists (PHASES.md
// P1-D1). With email codes switched off, only the SMS is sent.
export default function EmployerRegisterVerify({ phone, emailSent, smsSent, localCode }: Props) {
    const heading = emailSent ? applicantCodeText.heading : verifyText.phoneHeading;
    const emailText = smsSent ? applicantCodeText.bothSent : verifyText.smsPausedEmailed;

    return (
        <PublicLayout title={heading}>
            <AuthCard heading={heading}>
                <CodeEntry
                    sentTo={emailSent ? emailText : verifyText.sentTo}
                    recipient={emailSent ? null : phone}
                    localCode={localCode}
                    submitUrl={route('employer.register.verify.store')}
                    resendUrl={route('employer.register.resend')}
                    buttonLabel={emailSent ? applicantCodeText.button : verifyText.confirmPhoneButton}
                />
            </AuthCard>
        </PublicLayout>
    );
}
