import { BrandLogo } from '@/components/brand-logo';
import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';
import { adminNavText } from '@/content/admin';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

type NavItem = { label: string; routeName: string; permission: string | null };

// Links show only when the staff member's role allows the page. The server checks the
// permission again on every request (SECURITY.md item 5).
const navigation: NavItem[] = [
    { label: adminNavText.home, routeName: 'admin.home', permission: null },
    { label: adminNavText.kyc, routeName: 'admin.kyc.index', permission: 'view borrowers' },
    { label: adminNavText.accounts, routeName: 'admin.accounts.index', permission: 'view borrowers' },
    { label: adminNavText.employers, routeName: 'admin.employers.index', permission: 'manage employers' },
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
            <header className="border-b border-border bg-white">
                <div className="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-3 md:px-6 lg:flex-row lg:items-center lg:justify-between">
                    <BrandLogo href={route('admin.home')} />
                    <nav aria-label={adminNavText.label}>
                        <ul className="flex flex-wrap gap-2">
                            {navigation
                                .filter((item) => item.permission === null || permissions.includes(item.permission))
                                .map((item) => {
                                    const current = route().current(item.routeName);

                                    return (
                                        <li key={item.routeName}>
                                            <Link
                                                href={route(item.routeName)}
                                                aria-current={current ? 'page' : undefined}
                                                className={`inline-flex min-h-11 items-center rounded-sm px-3 text-body underline-offset-8 hover:text-emerald-dark hover:underline ${focusRing} ${
                                                    current ? 'text-emerald underline decoration-2' : 'text-ink'
                                                }`}
                                            >
                                                {item.label}
                                            </Link>
                                        </li>
                                    );
                                })}
                        </ul>
                    </nav>
                    <div className="flex min-w-0 items-center justify-between gap-3 lg:justify-end">
                        {staff && (
                            <span className="min-w-0 text-caption wrap-anywhere text-ink-muted">{staff.name}</span>
                        )}
                        <Link
                            href={route('admin.logout')}
                            method="post"
                            as="button"
                            className={`inline-flex min-h-11 shrink-0 items-center rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald-dark ${focusRing}`}
                        >
                            {adminNavText.logout}
                        </Link>
                    </div>
                </div>
            </header>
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
