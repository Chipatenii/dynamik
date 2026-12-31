import { Link } from '@inertiajs/react';
import { ChevronDown, CircleUserRound, LogOut, Menu, X, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { BrandLogo } from '@/components/brand-logo';
import { layoutText } from '@/content/ui';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

export type PortalPage = {
    label: string;
    routeName: string;
    icon: LucideIcon;
    section?: string;
    detailRoute?: string;
};

type Props = {
    menuId: string;
    homeRoute: string;
    navLabel: string;
    pages: PortalPage[];
    who: string | null;
    logoutRoute: string;
    logoutLabel: string;
    desktopTrail?: ReactNode;
};

export function isCurrentPage(page: PortalPage) {
    const section = page.routeName.replace(/\.index$/, '.*');
    return route().current(section) || (page.detailRoute !== undefined && route().current(page.detailRoute));
}

// Staff links are filtered by permission before grouping, so there are no empty sections.
export function PortalLinks({
    pages,
    horizontal = false,
    close,
}: {
    pages: PortalPage[];
    horizontal?: boolean;
    close?: () => void;
}) {
    return (
        <ul className={horizontal ? 'flex shrink-0 items-center gap-1' : 'space-y-1'}>
            {pages.map((page, index) => {
                const current = isCurrentPage(page);
                const Icon = page.icon;
                return (
                    <li key={page.routeName}>
                        {page.section && page.section !== pages[index - 1]?.section && (
                            <p className="px-3 pt-4 pb-2 text-caption font-semibold text-ink-muted">{page.section}</p>
                        )}
                        <Link
                            href={route(page.routeName)}
                            onClick={close}
                            aria-current={current ? 'page' : undefined}
                            className={`flex min-h-11 items-center gap-3 rounded-md px-3 py-2 text-body motion-safe:transition-colors ${focusRing} ${
                                current
                                    ? 'bg-emerald-tint font-semibold text-emerald-dark'
                                    : 'text-ink hover:bg-surface hover:text-emerald-dark'
                            }`}
                        >
                            <Icon aria-hidden="true" className="size-5 shrink-0" />
                            {page.label}
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}

export function PortalHeader({
    menuId,
    homeRoute,
    navLabel,
    pages,
    who,
    logoutRoute,
    logoutLabel,
    desktopTrail,
}: Props) {
    const drawer = useRef<HTMLDialogElement>(null);
    const account = useRef<HTMLDivElement>(null);

    function closeMenu() {
        drawer.current?.close();
    }

    useEffect(() => {
        const large = window.matchMedia('(min-width: 64rem)');
        function closeOverlays() {
            drawer.current?.close();
            account.current?.hidePopover();
        }
        large.addEventListener('change', closeOverlays);
        return () => {
            large.removeEventListener('change', closeOverlays);
        };
    }, []);

    const accountActions = (
        <>
            {who && <p className="text-caption wrap-anywhere text-ink-muted">{who}</p>}
            <Link
                href={route(logoutRoute)}
                method="post"
                as="button"
                onClick={closeMenu}
                className={`flex min-h-11 w-full items-center justify-center gap-2 rounded-md border border-border px-4 text-body font-semibold text-ink hover:border-emerald ${focusRing}`}
            >
                <LogOut className="size-4" aria-hidden="true" />
                {logoutLabel}
            </Link>
        </>
    );

    return (
        <>
            <header className="border-b border-border bg-white">
                <div
                    className={`flex items-center justify-between gap-4 px-4 md:px-6 ${desktopTrail ? 'lg:min-h-16' : 'mx-auto max-w-6xl'}`}
                >
                    <div className={desktopTrail ? 'lg:hidden' : undefined}>
                        <BrandLogo href={route(homeRoute)} />
                    </div>
                    {desktopTrail ?? (
                        <nav aria-label={navLabel} className="hidden lg:block">
                            <PortalLinks pages={pages} horizontal />
                        </nav>
                    )}
                    <div className="hidden max-w-60 min-w-0 lg:block">
                        <button
                            type="button"
                            popoverTarget={menuId + '-account'}
                            className={`flex min-h-11 max-w-full items-center gap-2 rounded-md px-2 text-body hover:bg-surface ${focusRing}`}
                        >
                            <CircleUserRound aria-hidden="true" className="size-5 shrink-0 text-emerald-dark" />
                            <span className="truncate">{who ?? navLabel}</span>
                            <ChevronDown aria-hidden="true" className="size-4 shrink-0" />
                        </button>
                        <div
                            ref={account}
                            popover="auto"
                            id={menuId + '-account'}
                            className="fixed inset-auto top-16 right-6 z-20 m-0 w-72 max-w-popover space-y-3 rounded-md border border-border bg-white p-4 text-ink shadow-sm"
                        >
                            {accountActions}
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label={layoutText.openMenu}
                        aria-haspopup="dialog"
                        aria-controls={menuId}
                        onClick={() => drawer.current?.showModal()}
                        className={`action-button inline-flex min-h-11 shrink-0 items-center justify-center gap-1.5 rounded-md bg-emerald-tint px-2 text-ink hover:bg-surface lg:hidden ${focusRing}`}
                    >
                        <Menu aria-hidden="true" className="size-5" />
                        <span className="text-caption font-semibold">{layoutText.menu}</span>
                    </button>
                </div>
            </header>
            <dialog
                id={menuId}
                ref={drawer}
                aria-label={navLabel}
                onClick={(event) => {
                    if (event.target === event.currentTarget) closeMenu();
                }}
                className="my-0 mr-0 ml-auto h-dvh max-h-none w-80 max-w-drawer border-0 bg-white p-0 text-ink shadow-md backdrop:bg-ink/50 motion-safe:transition-transform motion-safe:duration-200 motion-safe:starting:open:translate-x-full"
            >
                <div className="flex h-full flex-col">
                    <div className="flex items-center justify-between gap-3 border-b border-border px-4">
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
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        <nav aria-label={navLabel} className="p-4">
                            <PortalLinks pages={pages} close={closeMenu} />
                        </nav>
                        <div className="space-y-3 border-t border-border p-4">{accountActions}</div>
                    </div>
                </div>
            </dialog>
        </>
    );
}
