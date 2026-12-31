import { LogoLockup } from '@/components/logo-lockup';
import { Head, Link } from '@inertiajs/react';
import { ChevronDown, LogIn, Mail, MapPin, Menu, Phone, X } from 'lucide-react';
import { Fragment, type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { registerText } from '@/content/borrower';
import { applicantRegisterText } from '@/content/employer-application';
import { collateralLoans, company, employers, pageNames, salaryAdvances } from '@/content/site';
import { layoutText } from '@/content/ui';
import { emailHref, telephoneHref } from '@/lib/links';

type NavItem = {
    label: string;
    routeName: string;
};

type NavGroup = {
    label: string;
    items: NavItem[];
    // Which edge the list lines up with, so it never runs off a phone screen.
    align: 'start' | 'end';
};

// Two groups instead of one link per page (Innocent, 2 December 2026): menus on large
// screens, and sections in the side bar on phones. The logo links to the home page.
// How to apply is a link of its own, between the two menus (Innocent, 2 December 2026).
const howToApply: NavItem = { label: pageNames.howToApply, routeName: 'how-to-apply' };

const navigationGroups: [NavGroup, NavGroup] = [
    {
        label: layoutText.loanTypes,
        align: 'start',
        items: [
            { label: pageNames.salaryAdvances, routeName: 'salary-advances' },
            { label: pageNames.collateralLoans, routeName: 'collateral-backed-loans' },
        ],
    },
    {
        label: pageNames.about,
        align: 'end',
        items: [
            { label: pageNames.about, routeName: 'about' },
            { label: pageNames.employers, routeName: 'employers' },
            { label: pageNames.responsibleLending, routeName: 'responsible-lending' },
            { label: pageNames.contact, routeName: 'contact' },
        ],
    },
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
        <p className="mx-auto max-w-6xl px-6 py-4 text-caption text-ink-muted">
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

// A menu button that shows its group's pages below it. It opens on a tap or click, closes
// on a choice, Escape or a tap elsewhere, and works with the keyboard.
function NavMenu({
    group,
    open,
    onToggle,
    onClose,
}: {
    group: NavGroup;
    open: boolean;
    onToggle: () => void;
    onClose: () => void;
}) {
    const id = useId();
    const trigger = useRef<HTMLButtonElement>(null);
    const current = group.items.some((item) => route().current(item.routeName));

    return (
        <div
            className="relative"
            onBlur={(event) => {
                if (open && !event.currentTarget.contains(event.relatedTarget)) onClose();
            }}
            onKeyDown={(event) => {
                if (open && event.key === 'Escape') {
                    trigger.current?.focus();
                    onClose();
                }
            }}
        >
            <button
                ref={trigger}
                type="button"
                aria-expanded={open}
                aria-controls={id}
                onClick={onToggle}
                className={`inline-flex min-h-11 items-center gap-1 rounded-sm px-3 text-body hover:bg-emerald-tint hover:text-emerald-dark motion-safe:transition-colors motion-safe:duration-200 ${focusRing} ${
                    current || open ? 'bg-emerald-tint text-emerald-dark' : 'text-ink'
                }`}
            >
                {group.label}
                <ChevronDown
                    aria-hidden="true"
                    className={`size-4 shrink-0 motion-safe:transition-transform motion-safe:duration-200 ${open ? 'rotate-180' : ''}`}
                />
            </button>
            <ul
                id={id}
                hidden={!open}
                className={`public-reveal absolute top-full z-20 mt-2 w-64 max-w-popover space-y-1 rounded-md border border-border bg-white p-2 shadow-md ${
                    group.align === 'end' ? 'right-0' : 'left-0'
                }`}
            >
                {group.items.map((item) => (
                    <li key={item.routeName}>
                        <NavLink item={item} block onClick={onClose} />
                    </li>
                ))}
            </ul>
        </div>
    );
}

// Keep sign-in separate from starting a new application or enquiry.
function HeaderActions({ closeMenu }: { closeMenu?: () => void }) {
    const employer = route().current('employers') || route().current('employer.*');
    const signingIn = route().current('borrower.login');
    const inAccountFlow = route().current('borrower.*') || route().current('employer.*');
    const action = employer
        ? { name: 'employer.register', label: employers.button }
        : route().current('collateral-backed-loans')
          ? { name: 'contact', label: collateralLoans.button }
          : { name: 'borrower.register', label: salaryAdvances.button };

    return (
        <div className="flex flex-col gap-2 lg:flex-row lg:items-center lg:gap-4">
            {!signingIn && (
                <Link
                    href={route(employer ? 'employer.login' : 'borrower.login')}
                    aria-label={employer ? applicantRegisterText.loginLink : undefined}
                    onClick={closeMenu}
                    className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-md text-body font-semibold text-emerald-dark underline-offset-4 hover:underline ${focusRing}`}
                >
                    <LogIn aria-hidden="true" className="size-4 shrink-0" />
                    {employer && inAccountFlow ? applicantRegisterText.loginLink : registerText.loginLink}
                </Link>
            )}
            {(!inAccountFlow || signingIn) && (
                <Link
                    href={route(action.name)}
                    onClick={closeMenu}
                    className={`public-action inline-flex min-h-12 items-center justify-center rounded-md bg-emerald-dark px-4 py-2 text-center text-body font-semibold text-white hover:bg-emerald ${focusRing}`}
                >
                    <span>{signingIn ? registerText.button : action.label}</span>
                </Link>
            )}
        </div>
    );
}

export default function PublicLayout({ title, children }: { title: string; children: ReactNode }) {
    const [openGroup, setOpenGroup] = useState<string | null>(null);
    const employer = route().current('employers') || route().current('employer.*');
    const navigation = useRef<HTMLElement>(null);
    const drawer = useRef<HTMLDialogElement>(null);

    function closeMenu() {
        drawer.current?.close();
    }

    // A tap or click anywhere outside the menus closes them.
    useEffect(() => {
        if (openGroup === null) {
            return;
        }

        function closeOutside(event: PointerEvent) {
            if (event.target instanceof Node && navigation.current?.contains(event.target) !== true) {
                setOpenGroup(null);
            }
        }

        document.addEventListener('pointerdown', closeOutside);

        return () => {
            document.removeEventListener('pointerdown', closeOutside);
        };
    }, [openGroup]);

    // The side bar is for phones and tablets only, so it closes if the screen grows to the
    // large layout while it is open. 64rem is Tailwind's lg breakpoint.
    useEffect(() => {
        const large = window.matchMedia('(min-width: 64rem)');

        function closeOnLarge(event: MediaQueryListEvent) {
            if (event.matches) drawer.current?.close();
            else setOpenGroup(null);
        }

        large.addEventListener('change', closeOnLarge);

        return () => {
            large.removeEventListener('change', closeOnLarge);
        };
    }, []);

    return (
        // A full-height column, so the footer sits at the bottom of short pages.
        <div className="public-site flex min-h-screen flex-col">
            <Head title={title} />

            <a
                href="#main"
                className="sr-only rounded-md bg-white px-4 py-3 text-body text-ink focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-20"
            >
                {layoutText.skipLink}
            </a>

            <header className="relative z-10 border-b border-border bg-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-2 px-4 lg:gap-3 lg:px-6">
                    <Link
                        href={route('home')}
                        className={`inline-flex shrink-0 rounded-sm py-3.5 lg:py-4 ${focusRing}`}
                    >
                        <LogoLockup title={company.registeredName} />
                    </Link>

                    {/* Large screens: the two grouped menus between the logo and the account links. */}
                    <nav ref={navigation} aria-label={layoutText.mainNavigation} className="hidden lg:block">
                        <ul className="flex gap-1">
                            {navigationGroups.map((group, index) => (
                                <Fragment key={group.label}>
                                    {index === 1 && (
                                        <li>
                                            <NavLink item={howToApply} />
                                        </li>
                                    )}
                                    <li>
                                        <NavMenu
                                            group={group}
                                            open={openGroup === group.label}
                                            onToggle={() => {
                                                setOpenGroup((current) =>
                                                    current === group.label ? null : group.label,
                                                );
                                            }}
                                            onClose={() => {
                                                setOpenGroup(null);
                                            }}
                                        />
                                    </li>
                                </Fragment>
                            ))}
                        </ul>
                    </nav>

                    <div className="hidden lg:block">
                        <HeaderActions />
                    </div>

                    {!route().current('borrower.login') && !route().current('employer.login') && (
                        <Link
                            href={route(employer ? 'employer.login' : 'borrower.login')}
                            aria-label={employer ? layoutText.employerLogin : registerText.loginLink}
                            className={`ml-auto inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center text-body font-semibold text-emerald-dark hover:underline lg:hidden ${focusRing}`}
                        >
                            {registerText.loginLink}
                        </Link>
                    )}
                    <button
                        type="button"
                        aria-label={layoutText.openMenu}
                        aria-haspopup="dialog"
                        aria-controls="site-menu"
                        onClick={(event) => {
                            event.currentTarget.focus();
                            drawer.current?.showModal();
                        }}
                        className={`inline-flex size-11 shrink-0 items-center justify-center rounded-md text-ink hover:bg-surface lg:hidden ${focusRing}`}
                    >
                        <Menu aria-hidden="true" className="size-6" />
                    </button>
                </div>
            </header>

            {/* A modal dialog, so the browser keeps focus inside it, closes it on Escape and
                hands focus back to the menu icon afterwards. A tap on the dimmed page closes it too. */}
            <dialog
                id="site-menu"
                ref={drawer}
                aria-label={layoutText.mainNavigation}
                onClick={(event) => {
                    if (event.target === event.currentTarget) {
                        closeMenu();
                    }
                }}
                className="public-dialog public-drawer my-0 mr-0 ml-auto h-dvh max-h-none w-80 max-w-drawer border-0 bg-white p-0 text-ink shadow-md backdrop:bg-ink/50"
            >
                <div className="flex h-full min-h-96 flex-col">
                    <div className="flex items-center justify-between gap-3 border-b border-border px-4">
                        <Link
                            href={route('home')}
                            onClick={closeMenu}
                            className={`inline-flex shrink-0 rounded-sm py-3.5 lg:py-4 ${focusRing}`}
                        >
                            <LogoLockup title={company.registeredName} />
                        </Link>
                        <button
                            type="button"
                            aria-label={layoutText.closeMenu}
                            onClick={closeMenu}
                            className={`inline-flex size-11 shrink-0 items-center justify-center rounded-md text-ink hover:bg-surface ${focusRing}`}
                        >
                            <X aria-hidden="true" className="size-6" />
                        </button>
                    </div>

                    <nav
                        aria-label={layoutText.mainNavigation}
                        className="flex-1 divide-y divide-border overflow-y-auto overscroll-contain px-4"
                    >
                        {navigationGroups.map((group, index) => (
                            <Fragment key={group.label}>
                                {index === 1 && (
                                    <div className="py-4">
                                        <NavLink item={howToApply} block onClick={closeMenu} />
                                    </div>
                                )}
                                <div className="py-4">
                                    <p
                                        id={`menu-${group.align}`}
                                        className="px-3 text-caption font-semibold text-ink-muted"
                                    >
                                        {group.label}
                                    </p>
                                    <ul aria-labelledby={`menu-${group.align}`} className="mt-2 space-y-1">
                                        {group.items.map((item) => (
                                            <li key={item.routeName}>
                                                <NavLink item={item} block onClick={closeMenu} />
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            </Fragment>
                        ))}
                    </nav>

                    <div className="border-t border-border p-4">
                        <HeaderActions closeMenu={closeMenu} />
                    </div>
                </div>
            </dialog>

            <main id="main" tabIndex={-1} className="flex-1 focus:outline-none">
                {children}
            </main>

            <footer className="border-t border-border bg-emerald-tint">
                <div className="mx-auto grid max-w-6xl gap-8 px-6 py-12 text-body text-ink md:grid-cols-2">
                    <div className="space-y-2">
                        <p className="font-bold">{company.registeredName}</p>
                        <p>{company.description}</p>
                        <p className="text-caption text-ink-muted">{company.registration}</p>
                        <address className="mt-4 grid gap-x-6 not-italic sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2">
                            <p className="col-span-full mb-2 flex items-start gap-3">
                                <MapPin aria-hidden="true" className="mt-1 size-4 shrink-0 text-emerald-dark" />
                                {company.address}
                            </p>
                            {company.phones.map((phone) => (
                                <a
                                    key={phone}
                                    href={telephoneHref(phone)}
                                    className={`flex min-h-11 w-fit items-center gap-3 tabular-nums underline underline-offset-4 hover:text-emerald-dark ${focusRing}`}
                                >
                                    <Phone aria-hidden="true" className="size-4 shrink-0 text-emerald-dark" />
                                    {phone}
                                </a>
                            ))}
                            <a
                                href={emailHref(company.email)}
                                className={`col-span-full flex min-h-11 w-fit items-center gap-3 underline underline-offset-4 hover:text-emerald-dark ${focusRing}`}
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
                                        className={`inline-flex min-h-11 items-center wrap-anywhere underline-offset-4 hover:text-emerald-dark hover:underline ${focusRing}`}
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
