import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = {
    href: string;
    variant?: 'primary' | 'secondary';
    // A normal browser page load instead of an Inertia visit, for addresses outside the app's pages.
    fullPageLoad?: boolean;
    children: ReactNode;
};

const base =
    'inline-flex min-h-11 items-center justify-center rounded-md border px-6 text-center text-body font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// BRAND_UI.md section 5, Buttons.
const variants = {
    primary: 'border-emerald bg-emerald text-white hover:border-emerald-dark hover:bg-emerald-dark',
    secondary: 'border-emerald bg-white text-emerald hover:border-emerald-dark hover:text-emerald-dark',
};

export function ButtonLink({ href, variant = 'primary', fullPageLoad = false, children }: Props) {
    const className = `${base} ${variants[variant]}`;

    if (fullPageLoad || href.startsWith('#')) {
        return (
            <a href={href} className={className}>
                {children}
            </a>
        );
    }

    return (
        <Link href={href} className={className}>
            {children}
        </Link>
    );
}
