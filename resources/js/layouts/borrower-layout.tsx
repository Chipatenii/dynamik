import { BrandLogo } from '@/components/brand-logo';
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { dashboardText, portalNavText } from '@/content/borrower';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

const navigation = [
    { label: portalNavText.loans, routeName: 'borrower.dashboard' },
    { label: portalNavText.documents, routeName: 'borrower.documents.index' },
];

// The logged-in borrower portal. The logo joins the header once the SVG master arrives
// (BRAND_UI.md section 1).
export default function BorrowerLayout({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex min-h-screen flex-col bg-surface">
            <Head title={title} />
            <header className="border-b border-border bg-white">
                <div className="mx-auto flex min-h-16 max-w-6xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 md:px-6">
                    <BrandLogo href={route('borrower.dashboard')} />
                    <nav aria-label={portalNavText.label}>
                        <ul className="flex flex-wrap gap-2">
                            {navigation.map((item) => {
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
                    <Link
                        href={route('borrower.logout')}
                        method="post"
                        as="button"
                        className={`inline-flex min-h-11 items-center rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald-dark ${focusRing}`}
                    >
                        {dashboardText.logout}
                    </Link>
                </div>
            </header>
            <main id="main" className="flex-1">
                {children}
            </main>
        </div>
    );
}
