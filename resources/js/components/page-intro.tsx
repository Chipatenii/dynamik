import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';

type Props = {
    // The page name from the navigation, shown above the profile heading.
    pageName: string;
    heading: string;
    children?: ReactNode;
    image?: string;
};

export function PageIntro({ pageName, heading, children, image }: Props) {
    return (
        <PageSection tone="tint">
            <div className={image ? 'grid items-center gap-8 lg:grid-cols-2 lg:gap-12' : undefined}>
                <div>
                    <p className="text-body font-bold text-emerald-dark">{pageName}</p>
                    <h1 className="mt-2 max-w-3xl text-page-title text-ink">{heading}</h1>
                    {children !== undefined && (
                        <div className="mt-4 max-w-2xl space-y-4 text-body text-ink">{children}</div>
                    )}
                </div>
                {image && (
                    <img
                        src={image}
                        alt=""
                        width={1200}
                        height={800}
                        className="block aspect-3/2 w-full rounded-lg object-cover"
                    />
                )}
            </div>
        </PageSection>
    );
}
