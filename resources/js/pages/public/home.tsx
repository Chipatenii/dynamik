import { Link } from '@inertiajs/react';
import { ShieldCheck, Wallet } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PageSection } from '@/components/page-section';
import { home, lendingApproach, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';
import { appName } from '@/lib/links';

const products = [
    { ...lendingApproach.salaryAdvances, routeName: 'salary-advances', icon: Wallet },
    { ...lendingApproach.collateralLoans, routeName: 'collateral-backed-loans', icon: ShieldCheck },
];

export default function Home() {
    return (
        <PublicLayout title={appName}>
            <PageSection tone="tint">
                <div className="grid items-center gap-8 lg:grid-cols-[1fr_1.15fr] lg:gap-12">
                    <div>
                        <h1 className="text-page-title text-ink">{home.heading}</h1>
                        <p className="mt-4 max-w-xl text-body text-ink">{home.text}</p>
                        <div className="mt-8 grid gap-3 sm:flex sm:flex-wrap">
                            <ButtonLink href={route('borrower.register')}>{home.primaryButton}</ButtonLink>
                            <ButtonLink href="#our-lending-approach" variant="secondary">
                                {home.secondaryButton}
                            </ButtonLink>
                        </div>
                    </div>
                    <div className="rounded-lg bg-sky p-2">
                        <img
                            src="/images/salary-advance.webp"
                            alt=""
                            width={1200}
                            height={800}
                            fetchPriority="high"
                            className="block aspect-3/2 w-full rounded-md object-cover"
                        />
                    </div>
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
                        <li key={product.routeName} className="rounded-lg border border-border bg-white p-6 md:p-8">
                            <span className="mb-4 inline-flex size-11 items-center justify-center rounded-md bg-sky-tint text-emerald-dark">
                                <product.icon aria-hidden="true" className="size-5" />
                            </span>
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
