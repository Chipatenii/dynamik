import type { ReactNode } from 'react';

type Props = {
    tone?: 'white' | 'surface' | 'tint';
    compact?: boolean;
    spacious?: boolean;
    id?: string;
    labelledBy?: string;
    children: ReactNode;
};

const tones = {
    white: 'bg-white',
    surface: 'bg-surface',
    tint: 'bg-emerald-tint',
};

// Marketing sections have more room than account and portal screens.
export function PageSection({ tone = 'white', compact = false, spacious = false, id, labelledBy, children }: Props) {
    const spacing = spacious
        ? 'px-6 py-12 lg:py-16'
        : compact
          ? 'px-4 py-6 md:px-6 md:py-8'
          : 'px-4 py-8 md:px-6 md:py-12';
    return (
        <section id={id} aria-labelledby={labelledBy} className={`${tones[tone]} scroll-mt-4`}>
            <div className={`mx-auto max-w-6xl ${spacing}`}>{children}</div>
        </section>
    );
}
