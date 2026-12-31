import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = {
    href: string;
    variant?: 'primary' | 'secondary' | 'text';
    children: ReactNode;
};

const base =
    'public-action action-button inline-flex min-h-12 w-full items-center justify-center rounded-md border px-6 py-2 sm:w-auto text-center text-body font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// BRAND_UI.md section 5, Buttons.
const variants = {
    primary: 'border-emerald-dark bg-emerald-dark text-white hover:border-emerald hover:bg-emerald',
    text: 'border-transparent text-emerald-dark underline decoration-1 underline-offset-4 hover:decoration-2 sm:px-0 lg:text-white',
    secondary: 'border-emerald bg-white text-emerald-dark hover:border-emerald-dark hover:text-emerald-dark',
};

export function ButtonLink({ href, variant = 'primary', children }: Props) {
    const className = `${base} ${variants[variant]}`;

    // In-page anchors are plain links. Other pages are Inertia visits.
    if (href.startsWith('#')) {
        return (
            <a href={href} className={className}>
                <span className="inline-flex items-center justify-center gap-2">{children}</span>
            </a>
        );
    }

    return (
        <Link href={href} className={className}>
            <span className="inline-flex items-center justify-center gap-2">{children}</span>
        </Link>
    );
}
