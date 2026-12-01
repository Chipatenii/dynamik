import { Head, Link } from '@inertiajs/react';
import { LogIn, Mail, MapPin, Menu, Phone, X } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import { headerText } from '@/content/borrower';
import { company, pageNames } from '@/content/site';
import { layoutText } from '@/content/ui';
import { emailHref, telephoneHref } from '@/lib/links';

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

const featuredNavigation = mainNavigation.filter(({ routeName }) =>
    ['salary-advances', 'how-to-apply', 'employers', 'contact'].includes(routeName),
);

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

const copyrightYear = new Intl.DateTimeFormat('en-ZM', { year: 'numeric', timeZone: 'Africa/Lusaka' });

function Copyright() {
    const [year, setYear] = useState(() => copyrightYear.format(new Date()));

    useEffect(() => {
        function refreshYear() {
            setYear(copyrightYear.format(new Date()));
        }

        const timer = window.setInterval(refreshYear, 60_000);
        document.addEventListener('visibilitychange', refreshYear);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', refreshYear);
        };
    }, []);

    return (
        <p className="mx-auto max-w-6xl px-4 py-4 text-caption text-ink-muted md:px-6">
            © {year} {company.registeredName}
        </p>
    );
}

function NavLink({ item, block = false, onClick }: { item: NavItem; block?: boolean; onClick?: () => void }) {
    const current = route().current(item.routeName);

    return (
        <Link
            href={route(item.routeName)}
            onClick={onClick}
            aria-current={current ? 'page' : undefined}
            className={`${block ? 'flex' : 'inline-flex'} min-h-11 items-center rounded-sm px-3 text-body hover:bg-emerald-tint hover:text-emerald-dark motion-safe:transition-colors motion-safe:duration-200 ${focusRing} ${
                current ? 'bg-emerald-tint font-bold text-emerald-dark' : 'text-ink'
            }`}
        >
            {item.label}
        </Link>
    );
}

export default function PublicLayout({ title, children }: { title: string; children: ReactNode }) {
    const [menuOpen, setMenuOpen] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);

    return (
        // A full-height column, so the footer sits at the bottom of short pages.
        <div className="flex min-h-screen flex-col">
            <Head title={title} />

            <a
                href="#main"
                className="sr-only rounded-md bg-white px-4 py-3 text-body text-ink focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-20"
            >
                {layoutText.skipLink}
            </a>

            <header
                className="relative z-10 border-b border-border bg-white"
                onKeyDown={(event) => {
                    if (event.key === 'Escape' && menuOpen) {
                        setMenuOpen(false);
                        menuButton.current?.focus();
                    }
                }}
            >
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-4 md:px-6">
                    <Link href={route('home')} className={`inline-flex shrink-0 rounded-sm py-4 ${focusRing}`}>
                        <img
                            src="/brand/dynamik-logo-primary.svg"
                            alt={company.registeredName}
                            width={180}
                            height={53}
                            className="block h-auto w-[180px]"
                        />
                    </Link>

                    <nav aria-label={layoutText.mainNavigation} className="hidden lg:block">
                        <ul className="flex flex-wrap gap-1">
                            {featuredNavigation.map((item) => (
                                <li key={item.routeName}>
                                    <NavLink item={item} />
                                </li>
                            ))}
                        </ul>
                    </nav>

                    <div className="grid w-full grid-cols-2 gap-3 sm:flex sm:w-auto sm:flex-wrap">
                        <button
                            ref={menuButton}
                            type="button"
                            aria-expanded={menuOpen}
                            aria-controls="site-navigation"
                            onClick={() => {
                                setMenuOpen((open) => !open);
                            }}
                            className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-md border border-border px-4 text-body font-semibold text-ink hover:bg-surface ${focusRing}`}
                        >
                            {menuOpen ? (
                                <X aria-hidden="true" className="size-4 shrink-0" />
                            ) : (
                                <Menu aria-hidden="true" className="size-4 shrink-0" />
                            )}
                            {menuOpen ? layoutText.closeMenu : layoutText.openMenu}
                        </button>
                        <Link
                            href={route('borrower.login')}
                            className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-emerald px-4 text-body font-semibold text-white hover:bg-emerald-dark ${focusRing}`}
                        >
                            <LogIn aria-hidden="true" className="size-4 shrink-0" />
                            {headerText.login}
                        </Link>
                    </div>
                </div>

                <nav
                    id="site-navigation"
                    aria-label={layoutText.openMenu}
                    hidden={!menuOpen}
                    className="border-t border-border bg-surface"
                >
                    <ul className="mx-auto grid max-w-6xl gap-2 px-4 py-4 sm:grid-cols-2 md:px-6 lg:grid-cols-4">
                        {mainNavigation.map((item) => (
                            <li key={item.routeName}>
                                <NavLink
                                    item={item}
                                    block
                                    onClick={() => {
                                        setMenuOpen(false);
                                    }}
                                />
                            </li>
                        ))}
                    </ul>
                </nav>
            </header>

            <main id="main" tabIndex={-1} className="flex-1 focus:outline-none">
                {children}
            </main>

            <footer className="border-t border-border bg-emerald-tint">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 text-body text-ink md:grid-cols-2 md:px-6">
                    <div className="space-y-2">
                        <p className="font-bold">{company.registeredName}</p>
                        <p className="text-caption text-ink-muted">{company.registration}</p>
                        <address className="mt-4 space-y-2 not-italic">
                            <p className="flex items-start gap-3">
                                <MapPin aria-hidden="true" className="mt-1 size-4 shrink-0 text-emerald-dark" />
                                {company.address}
                            </p>
                            {company.phones.map((phone) => (
                                <a
                                    key={phone}
                                    href={telephoneHref(phone)}
                                    className={`flex min-h-11 w-fit items-center gap-3 tabular-nums underline underline-offset-4 ${focusRing}`}
                                >
                                    <Phone aria-hidden="true" className="size-4 shrink-0 text-emerald-dark" />
                                    {phone}
                                </a>
                            ))}
                            <a
                                href={emailHref(company.email)}
                                className={`flex min-h-11 w-fit items-center gap-3 underline underline-offset-4 ${focusRing}`}
                            >
                                <Mail aria-hidden="true" className="size-4 shrink-0 text-emerald-dark" />
                                {company.email}
                            </a>
                        </address>
                    </div>

                    <nav aria-label={layoutText.footerNavigation}>
                        <ul className="grid grid-cols-2 gap-x-4 gap-y-1 sm:gap-x-6">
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
                <div className="border-t border-border">
                    <Copyright />
                </div>
            </footer>
        </div>
    );
}
