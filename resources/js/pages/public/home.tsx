import { Link } from '@inertiajs/react';
import { Calculator, Building2, ClipboardList, ChevronRight, ShieldCheck, Wallet } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { home, lendingApproach, pageNames } from '@/content/site';
import { layoutText } from '@/content/ui';
import PublicLayout from '@/layouts/public-layout';
import { appName } from '@/lib/links';

const products = [
    { ...lendingApproach.salaryAdvances, routeName: 'salary-advances', icon: Wallet },
    { ...lendingApproach.collateralLoans, routeName: 'collateral-backed-loans', icon: ShieldCheck },
];

const shortcuts = [
    { label: layoutText.estimate, href: () => route('salary-advances') + '#loan-estimator', icon: Calculator },
    { label: pageNames.howToApply, href: () => route('how-to-apply'), icon: ClipboardList },
    { label: pageNames.employers, href: () => route('employers'), icon: Building2 },
];

export default function Home() {
    return (
        <PublicLayout title={appName}>
            <PageIntro
                layout="feature"
                heading={home.heading}
                image="/images/salary-advance.webp"
                actions={
                    <>
                        <ButtonLink href={route('borrower.register')}>{home.primaryButton}</ButtonLink>
                        <ButtonLink href="#our-lending-approach" variant="text">
                            {home.secondaryButton}
                        </ButtonLink>
                    </>
                }
            >
                <p>{home.text}</p>
            </PageIntro>

            <div className="mx-auto grid max-w-6xl gap-2 px-4 pb-6 md:grid-cols-3 md:px-6 lg:gap-4 lg:py-6">
                {shortcuts.map(({ label, href, icon: Icon }) => (
                    <Link
                        key={label}
                        href={href()}
                        className="action-button flex min-h-14 items-center gap-3 rounded-md border border-border px-4 py-3 text-body font-semibold text-ink hover:border-emerald hover:bg-emerald-tint focus-visible:outline-emerald lg:min-h-18"
                    >
                        <Icon aria-hidden="true" className="size-5 shrink-0 text-emerald-dark" />
                        {label}
                        <ChevronRight aria-hidden="true" className="ml-auto size-4 shrink-0 text-emerald-dark" />
                    </Link>
                ))}
            </div>
            <PageSection spacious tone="tint" id="our-lending-approach" labelledBy="lending-approach-heading">
                <h2 id="lending-approach-heading" className="text-section-heading text-balance text-ink">
                    {lendingApproach.heading}
                </h2>
                <p className="mt-3 max-w-2xl text-body text-pretty text-ink-muted">{lendingApproach.text}</p>
                <ul role="list" className="mt-8 grid gap-8 md:grid-cols-2 md:gap-12">
                    {products.map((product) => (
                        <li key={product.routeName}>
                            <Link
                                href={route(product.routeName)}
                                aria-labelledby={product.routeName}
                                aria-describedby={`${product.routeName}-description`}
                                className="group block h-full rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                            >
                                <div className="flex items-center gap-3">
                                    <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-md bg-white text-emerald-dark">
                                        <product.icon aria-hidden="true" className="size-5" />
                                    </span>
                                    <h3
                                        id={product.routeName}
                                        className="text-section-heading text-emerald-dark underline-offset-4 group-hover:underline"
                                    >
                                        {product.title}
                                    </h3>
                                    <ChevronRight
                                        aria-hidden="true"
                                        className="ml-auto size-5 shrink-0 text-emerald-dark motion-safe:transition-transform motion-safe:group-hover:translate-x-1"
                                    />
                                </div>
                                <p
                                    id={`${product.routeName}-description`}
                                    className="mt-3 max-w-md text-body text-pretty text-ink"
                                >
                                    {product.text}
                                </p>
                            </Link>
                        </li>
                    ))}
                </ul>
            </PageSection>
            <PageSection spacious labelledBy="approach-details">
                <div className="grid gap-4 md:grid-cols-3 md:gap-8">
                    <h2 id="approach-details" className="text-section-heading text-balance">
                        {pageNames.lendingApproach}
                    </h2>
                    <div className="space-y-4 text-body text-pretty text-ink md:col-span-2">
                        {home.introduction.map((paragraph) => (
                            <p key={paragraph}>{paragraph}</p>
                        ))}
                    </div>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
