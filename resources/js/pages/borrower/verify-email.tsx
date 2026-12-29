import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    email: string;
    localCode: string | null;
    signingUp: boolean;
    // Only at sign-up, where the mobile number gets a code of its own.
    smsPaused?: boolean;
    phoneCodeSent?: boolean;
};

// The first code of sign-up, which creates the account, and the last step of adding an address
// to an older account (PHASES.md P1-R5).
export default function VerifyEmail({ email, localCode, signingUp, smsPaused = false, phoneCodeSent = false }: Props) {
    const Layout = signingUp ? PublicLayout : BorrowerLayout;

    return (
        <Layout title={verifyText.emailHeading}>
            <AuthCard heading={verifyText.emailHeading}>
                {smsPaused && <p className="text-body text-ink">{verifyText.smsPausedLater}</p>}
                {!smsPaused && phoneCodeSent && <p className="text-body text-ink">{verifyText.bothSent}</p>}
                <CodeEntry
                    sentTo={verifyText.sentTo}
                    recipient={email}
                    localCode={localCode}
                    submitUrl={route(signingUp ? 'borrower.register.email.store' : 'borrower.email.verify.store')}
                    resendUrl={route(signingUp ? 'borrower.register.resend' : 'borrower.email.resend')}
                    buttonLabel={verifyText.confirmEmailButton}
                />
            </AuthCard>
        </Layout>
    );
}
