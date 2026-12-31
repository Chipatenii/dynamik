import type { ReactNode } from 'react';

type Props = {
    tone?: 'white' | 'mint' | 'sky';
    layout?: 'feature' | 'standard' | 'compact';
    groupPhoto?: boolean;
    pageName?: string;
    heading: string;
    children?: ReactNode;
    actions?: ReactNode;
    image: string;
};

const tones = { white: 'bg-white', mint: 'bg-emerald-tint', sky: 'bg-sky-tint' };
const layouts = {
    feature: 'public-feature',
    standard: '',
    compact: 'public-compact',
};

export function PageIntro({
    tone = 'white',
    layout = 'standard',
    groupPhoto = false,
    pageName,
    heading,
    children,
    actions,
    image,
}: Props) {
    const photo = image.slice(image.lastIndexOf('/') + 1);
    return (
        <section className={`public-intro relative ${tones[tone]} ${layouts[layout]}`}>
            <div className={`public-photo bg-sky lg:bg-ink ${groupPhoto ? 'public-group-photo' : ''}`}>
                <img
                    src={image}
                    srcSet={`/images/480/${photo} 480w, /images/768/${photo} 768w, ${image} 1200w`}
                    sizes={groupPhoto ? '(min-width: 64rem) 60vw, 100vw' : '(min-width: 64rem) 74vw, 100vw'}
                    alt=""
                    width={1200}
                    height={800}
                    fetchPriority="high"
                    className="block h-full object-cover"
                />
            </div>
            <div className="mx-auto max-w-6xl px-6">
                <div className="public-intro-copy settle relative mx-auto max-w-xl pt-6 pb-8 lg:mx-0 lg:w-5/12 lg:py-16">
                    <h1 className="font-bold tracking-tight text-balance">
                        {pageName && <span className="sr-only">{pageName} </span>}
                        {heading}
                    </h1>
                    {children && (
                        <div className="mt-4 space-y-4 text-body text-pretty text-ink-muted lg:text-white">
                            {children}
                        </div>
                    )}
                    {actions && (
                        <div className="mt-6 flex flex-col items-center gap-2 sm:flex-row sm:gap-6 lg:flex-wrap lg:gap-y-2 lg:*:focus-visible:outline-white">
                            {actions}
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}
