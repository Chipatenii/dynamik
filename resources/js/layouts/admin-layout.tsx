import { Head, Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    Building2,
    ChartColumn,
    ChevronRight,
    CirclePause,
    ClipboardList,
    FileSearch,
    Files,
    History,
    LayoutDashboard,
    MonitorSmartphone,
    PanelLeftClose,
    PanelLeftOpen,
    Percent,
    UserCog,
    Users,
    Wallet,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { BrandLogo } from '@/components/brand-logo';
import { IdleWarning } from '@/components/idle-warning';
import { isCurrentPage, type PortalPage, PortalHeader, PortalLinks } from '@/components/portal-header';
import { adminNavText as nav } from '@/content/admin';
import { layoutText } from '@/content/ui';

type NavItem = PortalPage & { permission?: string | string[] };

const navigation: NavItem[] = [
    { label: nav.home, routeName: 'admin.home', icon: LayoutDashboard },
    {
        label: nav.kyc,
        routeName: 'admin.kyc.index',
        icon: FileSearch,
        section: nav.borrowerGroup,
        permission: 'view borrowers',
    },
    {
        label: nav.accounts,
        routeName: 'admin.accounts.index',
        icon: Users,
        section: nav.borrowerGroup,
        permission: 'view borrowers',
    },
    {
        label: nav.advances,
        routeName: 'admin.advances.index',
        icon: Wallet,
        section: nav.loanGroup,
        permission: 'view advances',
    },
    {
        label: nav.payouts,
        routeName: 'admin.payouts.index',
        icon: Banknote,
        section: nav.loanGroup,
        permission: 'record payouts',
    },
    {
        label: nav.deductions,
        routeName: 'admin.deductions.index',
        icon: ClipboardList,
        section: nav.loanGroup,
        permission: 'view advances',
    },
    {
        label: nav.reports,
        routeName: 'admin.reports.index',
        icon: ChartColumn,
        section: nav.loanGroup,
        permission: 'view reports',
    },
    {
        label: nav.employers,
        routeName: 'admin.employers.index',
        icon: Building2,
        section: nav.employerGroup,
        permission: 'manage employers',
    },
    {
        label: nav.employerApplications,
        routeName: 'admin.employer-applications.index',
        icon: Files,
        section: nav.employerGroup,
        permission: ['approve employers', 'manage employers'],
    },
    {
        label: nav.employerHolds,
        routeName: 'admin.employer-holds.index',
        icon: CirclePause,
        section: nav.employerGroup,
        permission: ['approve employers', 'manage employers', 'record repayments'],
    },
    {
        label: nav.pricing,
        routeName: 'admin.pricing.index',
        icon: Percent,
        section: nav.adminGroup,
        permission: 'manage pricing',
    },
    {
        label: nav.staff,
        routeName: 'admin.staff.index',
        icon: UserCog,
        section: nav.adminGroup,
        permission: 'manage staff',
    },
    {
        label: nav.activity,
        routeName: 'admin.activity.index',
        icon: History,
        section: nav.adminGroup,
        permission: 'view activity log',
    },
    { label: nav.sessions, routeName: 'admin.sessions.index', icon: MonitorSmartphone, section: nav.personalGroup },
];

// Keep the user's layout choice while navigating within this tab.
function sidebarPreference() {
    try {
        return sessionStorage.getItem('staff-sidebar') !== 'closed';
    } catch {
        return true;
    }
}

export default function AdminLayout({ title, children }: { title: string; children: ReactNode }) {
    const { staff } = usePage().props;
    const permissions = staff?.permissions ?? [];
    const pages = navigation.filter(
        (item) =>
            item.permission === undefined ||
            [item.permission].flat().some((permission) => permissions.includes(permission)),
    );
    const current = pages.find(isCurrentPage);
    const [expanded, setExpanded] = useState(sidebarPreference);

    function toggleSidebar() {
        setExpanded(!expanded);
        try {
            sessionStorage.setItem('staff-sidebar', expanded ? 'closed' : 'open');
        } catch {
            // The toggle also works when the browser blocks storage.
        }
    }

    const ToggleIcon = expanded ? PanelLeftClose : PanelLeftOpen;
    const toggleLabel = expanded ? layoutText.closeMenu : layoutText.openMenu;
    return (
        <div className="flex min-h-screen bg-surface">
            <Head title={title} />
            <a href="#main" className="sr-only z-20 bg-white px-4 py-3 focus:not-sr-only focus:absolute">
                {layoutText.skipLink}
            </a>
            <aside
                id="staff-sidebar"
                className={`sticky top-0 hidden h-dvh w-68 shrink-0 flex-col border-r border-border bg-white ${expanded ? 'lg:flex' : ''}`}
            >
                <div className="px-6">
                    <BrandLogo href={route('admin.home')} />
                </div>
                <nav aria-label={nav.label} className="flex-1 overflow-y-auto px-3 pb-6">
                    <PortalLinks pages={pages} />
                </nav>
            </aside>
            <div className="min-w-0 flex-1">
                <PortalHeader
                    menuId="staff-menu"
                    homeRoute="admin.home"
                    navLabel={nav.label}
                    pages={pages}
                    who={staff?.name ?? null}
                    logoutRoute="admin.logout"
                    logoutLabel={nav.logout}
                    desktopTrail={
                        <div className="hidden min-w-0 flex-1 items-center gap-3 lg:flex">
                            <button
                                type="button"
                                aria-expanded={expanded}
                                aria-controls="staff-sidebar"
                                aria-label={toggleLabel}
                                title={toggleLabel}
                                onClick={toggleSidebar}
                                className="inline-flex size-11 shrink-0 items-center justify-center rounded-md hover:bg-surface focus-visible:outline-2 focus-visible:outline-emerald"
                            >
                                <ToggleIcon className="size-5" aria-hidden="true" />
                            </button>
                            <Link
                                href={route('admin.home')}
                                className="inline-flex min-h-11 shrink-0 items-center text-body text-ink-muted hover:underline"
                            >
                                {nav.home}
                            </Link>
                            {current && current.routeName !== 'admin.home' && (
                                <>
                                    <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-ink-muted" />
                                    <Link
                                        href={route(current.routeName)}
                                        className="inline-flex min-h-11 shrink-0 items-center text-body font-semibold hover:underline"
                                    >
                                        {current.label}
                                    </Link>
                                    {!route().current(current.routeName) && (
                                        <>
                                            <ChevronRight
                                                aria-hidden="true"
                                                className="size-4 shrink-0 text-ink-muted"
                                            />
                                            <span className="truncate text-body text-ink-muted">{title}</span>
                                        </>
                                    )}
                                </>
                            )}
                        </div>
                    }
                />
                <main
                    id="main"
                    tabIndex={-1}
                    className="mx-auto max-w-7xl px-4 py-6 wrap-anywhere focus:outline-none md:px-6 md:py-8"
                >
                    {children}
                </main>
            </div>
            <IdleWarning logoutRoute="admin.logout" />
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
