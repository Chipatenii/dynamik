import type { ReactNode } from 'react';

type Props = {
    tone?: 'white' | 'surface' | 'tint';
    id?: string;
    labelledBy?: string;
    children: ReactNode;
};

const tones = {
    white: 'bg-white',
    surface: 'bg-surface',
    tint: 'bg-emerald-tint',
};

// Full-width band with the page gutters from BRAND_UI.md section 5: 16 px on mobile, 24 px on desktop.
export function PageSection({ tone = 'white', id, labelledBy, children }: Props) {
    return (
        <section id={id} aria-labelledby={labelledBy} className={`${tones[tone]} scroll-mt-4`}>
            <div className="mx-auto max-w-6xl px-4 py-12 md:px-6 md:py-16">{children}</div>
        </section>
    );
}
