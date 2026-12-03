import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

type Props = {
    label: string;
    value: number;
    icon: LucideIcon;
    // Opens the list behind the number.
    href?: string;
    // Work waiting for someone. The label carries the meaning, the filled icon only draws the eye.
    attention?: boolean;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// A count with its label for the home pages (BRAND_UI.md section 5): a white card, one icon
// from Lucide and a 2 px hover lift at most.
export function StatTile({ label, value, icon: Icon, href, attention = false }: Props) {
    const body = (
        <>
            <span
                aria-hidden="true"
                className={`flex size-11 shrink-0 items-center justify-center rounded-md ${
                    attention && value > 0 ? 'bg-emerald text-white' : 'bg-emerald-tint text-emerald-dark'
                }`}
            >
                <Icon className="size-5" />
            </span>
            <span className="min-w-0">
                <span className="block text-body text-ink">{label}</span>
                <span className="mt-1 block text-amount text-ink tabular-nums">{value}</span>
            </span>
        </>
    );
    // Icon above the label on phones, so two tiles fit side by side; beside it from sm up.
    const shape =
        'flex h-full flex-col items-start gap-3 rounded-lg border border-border bg-white p-4 sm:flex-row sm:gap-4 sm:p-6';

    if (href === undefined) {
        return <div className={shape}>{body}</div>;
    }

    return (
        <Link
            href={href}
            className={`${shape} hover:border-emerald motion-safe:transition-[translate,border-color] motion-safe:duration-200 motion-safe:hover:-translate-y-0.5 ${focusRing}`}
        >
            {body}
        </Link>
    );
}
