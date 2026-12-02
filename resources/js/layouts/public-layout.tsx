import { LogoLockup } from '@/components/logo-lockup';
import { Head, Link } from '@inertiajs/react';
import { ChevronDown, LogIn, Mail, MapPin, Menu, Phone, X } from 'lucide-react';
import { Fragment, type ReactNode, useEffect, useId, useRef, useState } from 'react';
import { company, pageNames } from '@/content/site';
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
    const current = group.items.some((item) => route().current(item.routeName));

    return (
        <div className="relative">
            <button
                type="button"
                aria-expanded={open}
                aria-controls={id}
                onClick={onToggle}
                className={`inline-flex min-h-11 items-center gap-1 rounded-sm px-3 text-body hover:bg-emerald-tint hover:text-emerald-dark motion-safe:transition-colors motion-safe:duration-200 ${focusRing} ${
                    current || open ? 'font-bold text-emerald-dark' : 'text-ink'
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
                className={`absolute top-full z-20 mt-2 w-64 max-w-[calc(100vw-2rem)] space-y-1 rounded-md border border-border bg-white p-2 shadow-md ${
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

export default function PublicLayout({ title, children }: { title: string; children: ReactNode }) {
    const [openGroup, setOpenGroup] = useState<string | null>(null);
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
            if (event.matches) {
                drawer.current?.close();
            }
        }

        large.addEventListener('change', closeOnLarge);

        return () => {
            large.removeEventListener('change', closeOnLarge);
        };
    }, []);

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

            <header className="relative z-10 border-b border-border bg-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 md:px-6">
                    <Link href={route('home')} className={`inline-flex shrink-0 rounded-sm py-4 ${focusRing}`}>
                        <LogoLockup title={company.registeredName} />
                    </Link>

                    {/* Large screens: the two grouped menus between the logo and the Apply button. */}
                    <nav
                        ref={navigation}
                        aria-label={layoutText.mainNavigation}
                        className="hidden lg:block"
                        onKeyDown={(event) => {
                            if (event.key === 'Escape' && openGroup !== null) {
                                setOpenGroup(null);
                            }
                        }}
                    >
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

                    {/* Leads to the login page, which links to sign-up for new borrowers (Innocent, 2 December 2026). */}
                    <Link
                        href={route('borrower.login')}
                        className={`hidden min-h-11 items-center justify-center gap-2 rounded-md bg-emerald px-5 text-body font-semibold text-white hover:bg-emerald-dark lg:inline-flex ${focusRing}`}
                    >
                        <LogIn aria-hidden="true" className="size-4 shrink-0" />
                        {layoutText.apply}
                    </Link>

                    {/* Phones and tablets: only the logo and this icon show on top. Every link and
                        the Apply button sit in the side bar it opens (Innocent, 2 December 2026).
                        The icon has no visible words at Innocent's request, so screen readers get
                        the approved "Open menu" label instead. */}
                    <button
                        type="button"
                        aria-label={layoutText.openMenu}
                        aria-haspopup="dialog"
                        aria-controls="site-menu"
                        onClick={() => {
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
                className="my-0 mr-0 ml-auto h-dvh max-h-none w-80 max-w-[85vw] border-0 bg-white p-0 text-ink shadow-md backdrop:bg-ink/50 motion-safe:transition-[translate] motion-safe:duration-200 motion-safe:starting:open:translate-x-full"
            >
                <div className="flex h-full flex-col">
                    <div className="flex items-center justify-between gap-3 border-b border-border px-4">
                        <Link
                            href={route('home')}
                            onClick={closeMenu}
                            className={`inline-flex shrink-0 rounded-sm py-4 ${focusRing}`}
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
                        className="flex-1 divide-y divide-border overflow-y-auto px-4"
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
                        <Link
                            href={route('borrower.login')}
                            onClick={closeMenu}
                            className={`flex min-h-11 w-full items-center justify-center gap-2 rounded-md bg-emerald px-5 text-body font-semibold text-white hover:bg-emerald-dark ${focusRing}`}
                        >
                            <LogIn aria-hidden="true" className="size-4 shrink-0" />
                            {layoutText.apply}
                        </Link>
                    </div>
                </div>
            </dialog>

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
