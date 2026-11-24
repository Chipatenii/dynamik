import { Link } from '@inertiajs/react';
import { ButtonLink } from '@/components/button-link';
import { PageSection } from '@/components/page-section';
import { home, lendingApproach, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';
import { appName } from '@/lib/links';

const products = [
    { ...lendingApproach.salaryAdvances, routeName: 'salary-advances' },
    { ...lendingApproach.collateralLoans, routeName: 'collateral-backed-loans' },
];

export default function Home() {
    return (
        <PublicLayout title={appName}>
            <PageSection tone="tint">
                <h1 className="max-w-3xl text-page-title text-ink">{home.heading}</h1>
                <p className="mt-4 max-w-2xl text-body text-ink">{home.text}</p>
                <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                    {/* Points to How to apply until registration is built in P1-05. */}
                    <ButtonLink href={route('how-to-apply')}>{home.primaryButton}</ButtonLink>
                    <ButtonLink href="#our-lending-approach" variant="secondary">
                        {home.secondaryButton}
                    </ButtonLink>
                </div>
            </PageSection>

            <PageSection>
                <div className="max-w-3xl space-y-4 text-body text-ink">
                    {home.introduction.map((paragraph) => (
                        <p key={paragraph}>{paragraph}</p>
                    ))}
                </div>
            </PageSection>

            <PageSection tone="surface" id="our-lending-approach" labelledBy="lending-approach-heading">
                <p className="text-body font-bold text-ink-muted">{pageNames.lendingApproach}</p>
                <h2 id="lending-approach-heading" className="mt-2 text-section-heading text-ink">
                    {lendingApproach.heading}
                </h2>
                <p className="mt-4 max-w-2xl text-body text-ink">{lendingApproach.text}</p>
                <ul className="mt-8 grid gap-6 md:grid-cols-2">
                    {products.map((product) => (
                        <li key={product.routeName} className="rounded-md border border-border bg-white p-6">
                            <h3 className="text-card-heading">
                                <Link
                                    href={route(product.routeName)}
                                    className="text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                                >
                                    {product.title}
                                </Link>
                            </h3>
                            <p className="mt-3 text-body text-ink">{product.text}</p>
                        </li>
                    ))}
                </ul>
            </PageSection>
        </PublicLayout>
    );
}
