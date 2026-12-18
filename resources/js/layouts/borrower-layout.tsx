import { Head, usePage } from '@inertiajs/react';
import { Wallet, Files, Smartphone } from 'lucide-react';
import { layoutText } from '@/content/ui';
import type { ReactNode } from 'react';
import { IdleWarning } from '@/components/idle-warning';
import { type PortalPage, PortalHeader } from '@/components/portal-header';
import { dashboardText, portalNavText } from '@/content/borrower';

const navigation: PortalPage[] = [
    { label: portalNavText.loans, routeName: 'borrower.dashboard', icon: Wallet, detailRoute: 'borrower.advances.*' },
    { label: portalNavText.documents, routeName: 'borrower.documents.index', icon: Files },
    { label: portalNavText.payoutAccount, routeName: 'borrower.payout-account.edit', icon: Smartphone },
];

// The logged-in borrower portal, with the same header as the staff and employer portals.
export default function BorrowerLayout({ title, children }: { title: string; children: ReactNode }) {
    const { borrowerUser } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <a href="#main" className="sr-only z-20 bg-white px-4 py-3 focus:not-sr-only focus:absolute">
                {layoutText.skipLink}
            </a>
            <PortalHeader
                menuId="borrower-menu"
                homeRoute="borrower.dashboard"
                navLabel={portalNavText.label}
                pages={navigation}
                who={borrowerUser?.name ?? null}
                logoutRoute="borrower.logout"
                logoutLabel={dashboardText.logout}
            />
            <main id="main" tabIndex={-1} className="min-w-0 flex-1 wrap-anywhere focus:outline-none">
                {children}
            </main>
            <IdleWarning logoutRoute="borrower.logout" />
        </div>
    );
}
