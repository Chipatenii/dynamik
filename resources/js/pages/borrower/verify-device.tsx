import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    phone: string;
    localCode: string | null;
};

// Login from a device we do not know yet (SYSTEM_DESIGN.md section 8).
export default function VerifyDevice({ phone, localCode }: Props) {
    return (
        <PublicLayout title={verifyText.deviceHeading}>
            <AuthCard heading={verifyText.deviceHeading}>
                <p className="text-body text-ink">{verifyText.newDevice}</p>
                <CodeEntry
                    sentTo={verifyText.sentTo}
                    phone={phone}
                    localCode={localCode}
                    submitUrl={route('borrower.login.verify.store')}
                    resendUrl={route('borrower.login.resend')}
                    buttonLabel={verifyText.confirmDeviceButton}
                />
            </AuthCard>
        </PublicLayout>
    );
}
