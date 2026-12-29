import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    // Null when the number is not confirmed, so the code went to onlyEmail.
    phone: string | null;
    emailed: boolean;
    onlyEmail: string | null;
    smsPaused: boolean;
    localCode: string | null;
};

// Login from a device we do not know yet (SYSTEM_DESIGN.md section 8).
export default function VerifyDevice({ phone, emailed, onlyEmail, smsPaused, localCode }: Props) {
    return (
        <PublicLayout title={verifyText.deviceHeading}>
            <AuthCard heading={verifyText.deviceHeading}>
                <p className="text-body text-ink">{verifyText.newDevice}</p>
                {emailed && phone !== null && !smsPaused && (
                    <p className="text-body text-ink">{verifyText.alsoEmailed}</p>
                )}
                <CodeEntry
                    sentTo={smsPaused ? verifyText.smsPausedEmailed : verifyText.sentTo}
                    recipient={smsPaused ? null : (phone ?? onlyEmail)}
                    localCode={localCode}
                    submitUrl={route('borrower.login.verify.store')}
                    resendUrl={route('borrower.login.resend')}
                    buttonLabel={verifyText.confirmDeviceButton}
                />
            </AuthCard>
        </PublicLayout>
    );
}
