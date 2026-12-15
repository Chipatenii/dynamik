import type { ReactNode } from 'react';
import { PageSection } from '@/components/page-section';

type Props = {
    tone?: 'white' | 'tint' | 'surface';
    pageName?: string;
    heading: string;
    children?: ReactNode;
    actions?: ReactNode;
    image: string;
};

// Keep text and actions first in reading order. The phone image has a height
// ceiling so it cannot push the next section a full screen away on a tablet.
export function PageIntro({ tone = 'tint', pageName, heading, children, actions, image }: Props) {
    const photo = image.slice(image.lastIndexOf('/') + 1);
    return (
        <PageSection tone={tone}>
            <div className="grid items-center gap-6 md:grid-cols-2 md:gap-8 xl:gap-12">
                <div className="min-w-0">
                    <h1 className="text-page-title text-balance text-ink">
                        {pageName && <span className="sr-only">{pageName} </span>}
                        {heading}
                    </h1>
                    {children !== undefined && (
                        <div className="mt-4 max-w-xl space-y-4 text-body text-pretty text-ink">{children}</div>
                    )}
                    {actions && <div className="mt-6 flex flex-wrap items-center gap-3">{actions}</div>}
                </div>
                <img
                    src={image}
                    srcSet={`/images/480/${photo} 480w, /images/768/${photo} 768w, ${image} 1200w`}
                    sizes="(min-width: 80rem) 528px, (min-width: 72rem) 536px, (min-width: 48rem) calc(50vw - 40px), calc(100vw - 32px)"
                    alt=""
                    width={1200}
                    height={800}
                    fetchPriority="high"
                    className="block aspect-3/2 max-h-64 w-full rounded-lg bg-surface object-cover object-top md:max-h-96 md:object-center"
                />
            </div>
        </PageSection>
    );
}
