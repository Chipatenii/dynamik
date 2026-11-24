import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';

type Props = {
    // The page name from the navigation, shown above the profile heading.
    pageName: string;
    heading: string;
    children?: ReactNode;
};

export function PageIntro({ pageName, heading, children }: Props) {
    return (
        <PageSection>
            {/* Emerald text is used only on white, where it meets 4.5 to 1 (BRAND_UI.md section 2). */}
            <p className="text-body font-bold text-emerald">{pageName}</p>
            <h1 className="mt-2 max-w-3xl text-page-title text-ink">{heading}</h1>
            {children !== undefined && <div className="mt-4 max-w-2xl space-y-4 text-body text-ink">{children}</div>}
        </PageSection>
    );
}
