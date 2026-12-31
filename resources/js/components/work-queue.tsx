import type { LucideIcon } from 'lucide-react';
import { CircleCheck } from 'lucide-react';
import { type ReactNode, useId, useState } from 'react';
import { ButtonLink } from '@/components/button-link';

export type QueueItem = {
    label: string;
    count: number;
    icon: LucideIcon;
    action: string;
    href: string;
    body?: ReactNode;
    hasPreview?: boolean;
};

// Use real buttons, so a queue works by keyboard, touch and mouse without requiring a swipe.
// Keep mounted forms intact while switching between employee checks and requests.
export function WorkQueue({ heading, empty, items }: { heading: string; empty: string; items: QueueItem[] }) {
    const id = useId();
    const [chosen, setChosen] = useState<string | null>(null);
    const active = items.find((item) => item.href === chosen) ?? items.find((item) => item.count > 0) ?? items[0];
    if (active === undefined) return null;
    return (
        <section aria-labelledby={id} className="space-y-4">
            <h2 id={id} className="text-section-heading text-ink">
                {heading}
            </h2>
            <div className="overflow-hidden rounded-lg border border-border bg-white">
                {items.length === 1 ? (
                    <div className="flex flex-wrap items-center justify-between gap-3 bg-emerald-tint p-4 md:px-6">
                        <h3 className="flex items-center gap-2 text-card-heading text-ink">
                            <active.icon className="size-5 text-emerald-dark" aria-hidden="true" />
                            {active.label}
                        </h3>
                        <span className="text-section-heading text-emerald-dark tabular-nums">{active.count}</span>
                    </div>
                ) : (
                    <div
                        className={`grid gap-1 bg-surface p-2 ${items.length > 1 ? (items.length === 3 ? 'lg:grid-cols-3' : 'md:grid-cols-2') : ''}`}
                    >
                        {items.map(({ label, count, icon: Icon, href }, index) => (
                            <button
                                key={href}
                                type="button"
                                aria-pressed={active.href === href}
                                aria-controls={id + String(index)}
                                onClick={() => {
                                    setChosen(href);
                                }}
                                className={`action-button flex min-h-14 w-full items-center gap-3 rounded-md border px-3 py-2 text-left text-body font-semibold focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-emerald ${active.href === href ? 'border-emerald bg-emerald-tint text-ink' : 'border-transparent bg-white text-ink-muted hover:border-emerald'}`}
                            >
                                <Icon aria-hidden="true" className="size-5 shrink-0 text-emerald-dark" />
                                <span className="grow">{label}</span>
                                <span
                                    className={`min-w-8 rounded-sm px-2 py-1 text-center font-bold tabular-nums ${active.href === href ? 'bg-emerald-dark text-white' : 'bg-sky-tint text-ink'}`}
                                >
                                    {count}
                                </span>
                            </button>
                        ))}
                    </div>
                )}
                {items.map((item, index) => (
                    <div
                        id={id + String(index)}
                        key={item.href}
                        hidden={active.href !== item.href}
                        className="settle space-y-4 border-t border-border p-4 md:p-6"
                    >
                        {item.count === 0 ? (
                            <p role="status" className="flex items-start gap-2 text-body text-ink-muted">
                                <CircleCheck aria-hidden="true" className="mt-0.5 size-5 shrink-0 text-emerald-dark" />
                                {empty}
                            </p>
                        ) : (
                            item.body
                        )}
                        <ButtonLink
                            href={item.href}
                            variant={item.count === 0 || item.hasPreview ? 'secondary' : 'primary'}
                        >
                            {item.action}
                        </ButtonLink>
                    </div>
                ))}
            </div>
        </section>
    );
}

export function QueueRow({
    name,
    primary,
    detail,
    action,
    href,
}: {
    name: string;
    primary: boolean;
    detail: ReactNode;
    action: string;
    href: string;
}) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-4 first:pt-0">
            <div className="min-w-0 flex-1 basis-44 wrap-anywhere">
                <h3 className="text-body font-semibold text-ink">{name}</h3>
                <div className="mt-1 space-y-1 text-caption text-ink-muted">{detail}</div>
            </div>
            <ButtonLink href={href} variant={primary ? 'primary' : 'secondary'}>
                {action}
            </ButtonLink>
        </li>
    );
}
