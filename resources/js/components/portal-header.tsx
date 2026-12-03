import { Link } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { BrandLogo } from '@/components/brand-logo';
import { layoutText } from '@/content/ui';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

export type PortalPage = { label: string; routeName: string };

type Props = {
    // Unique per portal, so the menu icon can point at its own side bar.
    menuId: string;
    homeRoute: string;
    navLabel: string;
    pages: PortalPage[];
    // Who is logged in, shown beside the log out button.
    who: string | null;
    logoutRoute: string;
    logoutLabel: string;
};

function LogoutButton({
    routeName,
    label,
    onClick,
    wide = false,
}: {
    routeName: string;
    label: string;
    onClick?: () => void;
    wide?: boolean;
}) {
    return (
        <Link
            href={route(routeName)}
            method="post"
            as="button"
            onClick={onClick}
            className={`${wide ? 'flex w-full justify-center' : 'inline-flex shrink-0'} min-h-11 items-center rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald-dark ${focusRing}`}
        >
            {label}
        </Link>
    );
}

// The header of the staff, employer and borrower portals. Large screens: the logo, who is
// logged in and the log out button, with the portal's pages on a row of their own below, so
// they never wrap. Phones and tablets: only the logo and a menu icon, with everything else in
// a side bar, as on the public site (Innocent, 3 December 2026).
export function PortalHeader({ menuId, homeRoute, navLabel, pages, who, logoutRoute, logoutLabel }: Props) {
    const drawer = useRef<HTMLDialogElement>(null);

    function closeMenu() {
        drawer.current?.close();
    }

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
        <>
            <header className="border-b border-border bg-white">
                <div className="mx-auto max-w-6xl px-4 md:px-6">
                    <div className="flex items-center justify-between gap-3">
                        <BrandLogo href={route(homeRoute)} />

                        <div className="hidden min-w-0 items-center justify-end gap-3 lg:flex">
                            {who !== null && (
                                <span className="min-w-0 text-caption wrap-anywhere text-ink-muted">{who}</span>
                            )}
                            <LogoutButton routeName={logoutRoute} label={logoutLabel} />
                        </div>

                        {/* The icon has no visible words, so screen readers get the approved
                            "Open menu" label instead. */}
                        <button
                            type="button"
                            aria-label={layoutText.openMenu}
                            aria-haspopup="dialog"
                            aria-controls={menuId}
                            onClick={() => {
                                drawer.current?.showModal();
                            }}
                            className={`inline-flex size-11 shrink-0 items-center justify-center rounded-md text-ink hover:bg-surface lg:hidden ${focusRing}`}
                        >
                            <Menu aria-hidden="true" className="size-6" />
                        </button>
                    </div>

                    <nav aria-label={navLabel} className="hidden pb-2 lg:block">
                        {/* Pulled left by the links' padding, so the first word lines up with the logo. */}
                        <ul className="-ml-3 flex flex-wrap gap-x-2">
                            {pages.map((page) => {
                                const current = route().current(page.routeName);

                                return (
                                    <li key={page.routeName}>
                                        <Link
                                            href={route(page.routeName)}
                                            aria-current={current ? 'page' : undefined}
                                            className={`inline-flex min-h-11 items-center rounded-sm px-3 text-body underline-offset-8 hover:text-emerald-dark hover:underline ${focusRing} ${
                                                current ? 'text-emerald underline decoration-2' : 'text-ink'
                                            }`}
                                        >
                                            {page.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>
                </div>
            </header>

            {/* A modal dialog, so the browser keeps focus inside it, closes it on Escape and
                hands focus back to the menu icon afterwards. A tap on the dimmed page closes it too. */}
            <dialog
                id={menuId}
                ref={drawer}
                aria-label={navLabel}
                onClick={(event) => {
                    if (event.target === event.currentTarget) {
                        closeMenu();
                    }
                }}
                className="my-0 mr-0 ml-auto h-dvh max-h-none w-80 max-w-[85vw] border-0 bg-white p-0 text-ink shadow-md backdrop:bg-ink/50 motion-safe:transition-[translate] motion-safe:duration-200 motion-safe:starting:open:translate-x-full"
            >
                <div className="flex h-full flex-col">
                    <div className="flex items-center justify-between gap-3 border-b border-border px-4">
                        {/* Not a link here: the portal's home is the first page in the list below. */}
                        <BrandLogo />
                        <button
                            type="button"
                            aria-label={layoutText.closeMenu}
                            onClick={closeMenu}
                            className={`inline-flex size-11 shrink-0 items-center justify-center rounded-md text-ink hover:bg-surface ${focusRing}`}
                        >
                            <X aria-hidden="true" className="size-6" />
                        </button>
                    </div>

                    <nav aria-label={navLabel} className="flex-1 overflow-y-auto p-4">
                        <ul className="space-y-1">
                            {pages.map((page) => {
                                const current = route().current(page.routeName);

                                return (
                                    <li key={page.routeName}>
                                        {/* Closes the side bar itself, as a page that links to itself
                                            keeps the layout, and so the open side bar, in place. */}
                                        <Link
                                            href={route(page.routeName)}
                                            onClick={closeMenu}
                                            aria-current={current ? 'page' : undefined}
                                            className={`flex min-h-11 items-center rounded-sm px-3 text-body hover:bg-emerald-tint hover:text-emerald-dark motion-safe:transition-colors motion-safe:duration-200 ${focusRing} ${
                                                current ? 'bg-emerald-tint font-bold text-emerald-dark' : 'text-ink'
                                            }`}
                                        >
                                            {page.label}
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    </nav>

                    <div className="space-y-3 border-t border-border p-4">
                        {who !== null && <p className="text-caption wrap-anywhere text-ink-muted">{who}</p>}
                        <LogoutButton routeName={logoutRoute} label={logoutLabel} onClick={closeMenu} wide />
                    </div>
                </div>
            </dialog>
        </>
    );
}
