import type { ReactNode } from 'react';

type Props = {
    title: string;
    intro?: string;
    action?: ReactNode;
};

export function PageHeading({ title, intro, action }: Props) {
    return (
        <header className="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
            <div className="min-w-0 space-y-2">
                <h1 className="text-page-title wrap-anywhere text-ink">{title}</h1>
                {intro && <p className="max-w-3xl text-body text-ink-muted">{intro}</p>}
            </div>
            {action}
        </header>
    );
}

export function ListMessage({ children }: { children: ReactNode }) {
    return <p className="rounded-lg border border-border bg-white p-4 text-body text-ink md:p-6">{children}</p>;
}
