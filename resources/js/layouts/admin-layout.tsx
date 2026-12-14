import { BrandLogo } from '@/components/brand-logo';
import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';
import { type PortalPage, PortalHeader } from '@/components/portal-header';
import { adminNavText } from '@/content/admin';

// A page shows when the staff member has any of its permissions, or always when it has none.
type NavItem = PortalPage & { permission: string | string[] | null };

// Links show only when the staff member's role allows the page. The server checks the
// permission again on every request (SECURITY.md item 5).
const navigation: NavItem[] = [
    { label: adminNavText.home, routeName: 'admin.home', permission: null },
    { label: adminNavText.kyc, routeName: 'admin.kyc.index', permission: 'view borrowers' },
    { label: adminNavText.accounts, routeName: 'admin.accounts.index', permission: 'view borrowers' },
    { label: adminNavText.advances, routeName: 'admin.advances.index', permission: 'view advances' },
    { label: adminNavText.payouts, routeName: 'admin.payouts.index', permission: 'record payouts' },
    { label: adminNavText.deductions, routeName: 'admin.deductions.index', permission: 'view advances' },
    { label: adminNavText.employers, routeName: 'admin.employers.index', permission: 'manage employers' },
    {
        label: adminNavText.employerApplications,
        routeName: 'admin.employer-applications.index',
        permission: ['approve employers', 'manage employers'],
    },
    { label: adminNavText.pricing, routeName: 'admin.pricing.index', permission: 'manage pricing' },
    { label: adminNavText.staff, routeName: 'admin.staff.index', permission: 'manage staff' },
    { label: adminNavText.activity, routeName: 'admin.activity.index', permission: 'view activity log' },
    { label: adminNavText.sessions, routeName: 'admin.sessions.index', permission: null },
];

export default function AdminLayout({ title, children }: { title: string; children: ReactNode }) {
    const { staff } = usePage().props;
    const permissions = staff?.permissions ?? [];

    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <PortalHeader
                menuId="staff-menu"
                homeRoute="admin.home"
                navLabel={adminNavText.label}
                pages={navigation.filter(
                    (item) =>
                        item.permission === null ||
                        [item.permission].flat().some((permission) => permissions.includes(permission)),
                )}
                who={staff?.name ?? null}
                logoutRoute="admin.logout"
                logoutLabel={adminNavText.logout}
            />
            <main id="main" className="flex-1">
                <PageSection tone="surface">{children}</PageSection>
            </main>
        </div>
    );
}

// The staff login, 2FA and password pages, with no links to the rest of the site.
export function AdminGuestLayout({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <header className="border-b border-border bg-white">
                <div className="mx-auto flex max-w-6xl px-4 md:px-6">
                    <BrandLogo />
                </div>
            </header>
            <main id="main" className="flex-1">
                {children}
            </main>
        </div>
    );
}
