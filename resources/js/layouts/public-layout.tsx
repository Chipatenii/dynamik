import { Head, Link } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { headerText } from '@/content/borrower';
import { company, pageNames } from '@/content/site';
import { layoutText } from '@/content/ui';
import { emailHref } from '@/lib/links';

type NavItem = {
    label: string;
    routeName: string;
};

const mainNavigation: NavItem[] = [
    { label: pageNames.home, routeName: 'home' },
    { label: pageNames.about, routeName: 'about' },
    { label: pageNames.salaryAdvances, routeName: 'salary-advances' },
    { label: pageNames.collateralLoans, routeName: 'collateral-backed-loans' },
    { label: pageNames.howToApply, routeName: 'how-to-apply' },
    { label: pageNames.employers, routeName: 'employers' },
    { label: pageNames.responsibleLending, routeName: 'responsible-lending' },
    { label: pageNames.contact, routeName: 'contact' },
];

// The footer links in CONTENT.md section 10, in the same order.
const footerNavigation: NavItem[] = [
    { label: pageNames.salaryAdvances, routeName: 'salary-advances' },
    { label: pageNames.collateralLoans, routeName: 'collateral-backed-loans' },
    { label: pageNames.howToApply, routeName: 'how-to-apply' },
    { label: pageNames.employers, routeName: 'employers' },
    { label: pageNames.responsibleLending, routeName: 'responsible-lending' },
    { label: pageNames.contact, routeName: 'contact' },
    { label: pageNames.terms, routeName: 'terms-and-conditions' },
    { label: pageNames.privacy, routeName: 'privacy-notice' },
];

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function NavLink({ item, block = false }: { item: NavItem; block?: boolean }) {
    const current = route().current(item.routeName);

    return (
        <Link
            href={route(item.routeName)}
            aria-current={current ? 'page' : undefined}
            className={`${block ? 'flex' : 'inline-flex'} min-h-11 items-center rounded-sm px-3 text-body underline-offset-8 hover:text-emerald-dark hover:underline ${focusRing} ${
                current ? 'text-emerald underline decoration-2' : 'text-ink'
            }`}
        >
            {item.label}
        </Link>
    );
}

export default function PublicLayout({ title, children }: { title: string; children: ReactNode }) {
    const [menuOpen, setMenuOpen] = useState(false);

    return (
        // A full-height column, so the footer sits at the bottom of short pages.
        <div className="flex min-h-screen flex-col">
            <Head title={title} />

            <a
                href="#main"
                className="sr-only rounded-md bg-white px-4 py-3 text-body text-ink focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-10"
            >
                {layoutText.skipLink}
            </a>

            <header className="border-b border-border bg-white">
                {/* The logo goes here once the trimmed SVG master is supplied (BRAND_UI.md section 1). */}
                <div className="mx-auto flex min-h-16 max-w-6xl items-center justify-end gap-3 px-4 md:px-6">
                    <nav aria-label={layoutText.mainNavigation} className="mr-auto hidden lg:block">
                        <ul className="flex flex-wrap gap-1">
                            {mainNavigation.map((item) => (
                                <li key={item.routeName}>
                                    <NavLink item={item} />
                                </li>
                            ))}
                        </ul>
                    </nav>

                    <Link
                        href={route('borrower.login')}
                        className={`inline-flex min-h-11 items-center rounded-md border border-emerald bg-white px-4 text-body font-semibold text-emerald hover:border-emerald-dark hover:text-emerald-dark ${focusRing}`}
                    >
                        {headerText.login}
                    </Link>

                    <button
                        type="button"
                        aria-expanded={menuOpen}
                        aria-controls="mobile-navigation"
                        onClick={() => {
                            setMenuOpen((open) => !open);
                        }}
                        className={`inline-flex min-h-11 items-center gap-2 rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald-dark lg:hidden ${focusRing}`}
                    >
                        {menuOpen ? (
                            <X aria-hidden="true" className="size-4" />
                        ) : (
                            <Menu aria-hidden="true" className="size-4" />
                        )}
                        {menuOpen ? layoutText.closeMenu : layoutText.openMenu}
                    </button>
                </div>

                {menuOpen && (
                    <nav
                        id="mobile-navigation"
                        aria-label={layoutText.mainNavigation}
                        className="border-t border-border lg:hidden"
                    >
                        <ul className="mx-auto max-w-6xl px-4 py-2 md:px-6">
                            {mainNavigation.map((item) => (
                                <li key={item.routeName}>
                                    <NavLink item={item} block />
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}
            </header>

            <main id="main" tabIndex={-1} className="flex-1 focus:outline-none">
                {children}
            </main>

            <footer className="border-t border-border bg-surface">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 text-body text-ink md:grid-cols-2 md:px-6">
                    <div className="space-y-2">
                        <p className="font-bold">{company.registeredName}</p>
                        <p className="text-caption text-ink-muted">{company.registration}</p>
                        <address className="space-y-2 not-italic">
                            <p>{company.address}</p>
                            <p className="tabular-nums">{company.phonesInText}</p>
                            <p>
                                <a
                                    href={emailHref(company.email)}
                                    className={`inline-flex min-h-11 items-center underline ${focusRing}`}
                                >
                                    {company.email}
                                </a>
                            </p>
                        </address>
                    </div>

                    <nav aria-label={layoutText.footerNavigation}>
                        <ul className="grid gap-x-6 sm:grid-cols-2">
                            {footerNavigation.map((item) => (
                                <li key={item.routeName}>
                                    <Link
                                        href={route(item.routeName)}
                                        className={`inline-flex min-h-11 items-center underline-offset-4 hover:underline ${focusRing}`}
                                    >
                                        {item.label}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </nav>
                </div>
            </footer>
        </div>
    );
}
