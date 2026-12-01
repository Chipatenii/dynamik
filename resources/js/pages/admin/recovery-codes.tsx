import { AuthCard } from '@/components/auth-card';
import { ButtonLink } from '@/components/button-link';
import { twoFactorText } from '@/content/admin';
import { AdminGuestLayout } from '@/layouts/admin-layout';

export default function RecoveryCodes({ codes }: { codes: string[] }) {
    return (
        <AdminGuestLayout title={twoFactorText.recoveryHeading}>
            <AuthCard heading={twoFactorText.recoveryHeading}>
                <p className="text-body text-ink">{twoFactorText.recoveryCodesIntro}</p>
                <ul className="grid gap-3 rounded-md border border-border bg-surface p-4 sm:grid-cols-2">
                    {codes.map((code) => (
                        <li key={code} className="font-semibold wrap-anywhere text-ink tabular-nums">
                            {code}
                        </li>
                    ))}
                </ul>
                <ButtonLink href={route('admin.home')}>{twoFactorText.recoveryContinue}</ButtonLink>
            </AuthCard>
        </AdminGuestLayout>
    );
}
