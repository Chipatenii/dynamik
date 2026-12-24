import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    email: string;
    localCode: string | null;
    signingUp: boolean;
};

// The last step of sign-up, and of adding an address to an older account (PHASES.md P1-R5).
export default function VerifyEmail({ email, localCode, signingUp }: Props) {
    const Layout = signingUp ? PublicLayout : BorrowerLayout;

    return (
        <Layout title={verifyText.emailHeading}>
            <AuthCard heading={verifyText.emailHeading}>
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
