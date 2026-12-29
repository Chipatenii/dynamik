import { Link } from '@inertiajs/react';
import { AuthCard } from '@/components/auth-card';
import { CodeEntry } from '@/components/code-entry';
import { verifyText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    phone: string;
    localCode: string | null;
    // Null while the account does not exist yet, when the number cannot wait.
    laterUrl: string | null;
};

export default function VerifyPhone({ phone, localCode, laterUrl }: Props) {
    const loggedIn = laterUrl !== null;
    const Layout = loggedIn ? BorrowerLayout : PublicLayout;

    return (
        <Layout title={verifyText.phoneHeading}>
            <AuthCard heading={verifyText.phoneHeading}>
                <CodeEntry
                    sentTo={verifyText.sentTo}
                    recipient={phone}
                    localCode={localCode}
                    submitUrl={route(loggedIn ? 'borrower.phone.verify.store' : 'borrower.register.verify.store')}
                    resendUrl={route(loggedIn ? 'borrower.phone.resend' : 'borrower.register.resend')}
                    buttonLabel={verifyText.confirmPhoneButton}
                    laterUrl={laterUrl}
                />
                {loggedIn && (
                    <Link
                        href={route('borrower.phone.edit')}
                        className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        {verifyText.changeNumber}
                    </Link>
                )}
            </AuthCard>
        </Layout>
    );
}
