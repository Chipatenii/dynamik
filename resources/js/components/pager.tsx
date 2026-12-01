import { Link } from '@inertiajs/react';

const linkStyle =
    'inline-flex min-h-11 items-center rounded-md border border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// Previous and next links for a long list.
export function Pager({
    previous,
    next,
    previousLabel,
    nextLabel,
}: {
    previous: string | null;
    next: string | null;
    previousLabel: string;
    nextLabel: string;
}) {
    if (previous === null && next === null) {
        return null;
    }

    return (
        <nav className="flex flex-wrap gap-3">
            {previous !== null && (
                <Link href={previous} className={linkStyle}>
                    {previousLabel}
                </Link>
            )}
            {next !== null && (
                <Link href={next} className={linkStyle}>
                    {nextLabel}
                </Link>
            )}
        </nav>
    );
}
