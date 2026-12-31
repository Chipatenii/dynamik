import type { ReactNode } from 'react';

export type BadgeTone = 'success' | 'info' | 'danger' | 'neutral';

// BRAND_UI.md section 5, Tables and lists: a labelled badge with ink text. The danger tone
// uses danger text on white, as no light danger background is an approved colour. The
// word inside always carries the meaning, never the colour alone.
const tones: Record<BadgeTone, string> = {
    success: 'border-emerald-tint bg-emerald-tint text-ink',
    info: 'border-sky-tint bg-sky-tint text-ink',
    danger: 'border-danger bg-white text-danger',
    neutral: 'border-border bg-surface text-ink',
};

// An employer's status (PHASES.md P2-E5).
export const employerStatusTones: Record<'active' | 'on_hold' | 'inactive', BadgeTone> = {
    active: 'success',
    on_hold: 'danger',
    inactive: 'neutral',
};

export function StatusBadge({ tone, children }: { tone: BadgeTone; children: ReactNode }) {
    return (
        <span
            className={`inline-flex w-fit max-w-full shrink-0 items-center rounded-sm border px-2 py-1 text-left text-caption wrap-anywhere ${tones[tone]}`}
        >
            {children}
        </span>
    );
}
