import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { type PortalPage, PortalHeader } from '@/components/portal-header';
import { dashboardText, portalNavText } from '@/content/borrower';

const navigation: PortalPage[] = [
    { label: portalNavText.loans, routeName: 'borrower.dashboard' },
    { label: portalNavText.documents, routeName: 'borrower.documents.index' },
    { label: portalNavText.payoutAccount, routeName: 'borrower.payout-account.edit' },
];

// The logged-in borrower portal, with the same header as the staff and employer portals.
export default function BorrowerLayout({ title, children }: { title: string; children: ReactNode }) {
    const { borrowerUser } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <PortalHeader
                menuId="borrower-menu"
                homeRoute="borrower.dashboard"
                navLabel={portalNavText.label}
                pages={navigation}
                who={borrowerUser?.name ?? null}
                logoutRoute="borrower.logout"
                logoutLabel={dashboardText.logout}
            />
            <main id="main" className="flex-1">
                {children}
            </main>
        </div>
    );
}
