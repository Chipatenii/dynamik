import { MapPin } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { about, collateralLoans, company, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

export default function About() {
    const [background, products, approach] = about.company;
    return (
        <PublicLayout title={pageNames.about}>
            <PageIntro
                groupPhoto
                tone="sky"
                pageName={pageNames.about}
                heading={about.companyHeading}
                image="/images/about-team.webp"
                actions={<ButtonLink href={route('contact')}>{pageNames.contact}</ButtonLink>}
            >
                <p>{products}</p>
            </PageIntro>
            <PageSection spacious>
                <div className="mx-auto max-w-3xl space-y-6">
                    <p className="text-body text-pretty">{background}</p>
                    <p className="flex items-start gap-2 text-ink-muted">
                        <MapPin aria-hidden="true" className="mt-1 size-4 shrink-0 text-emerald-dark" />
                        {company.address}
                    </p>
                </div>
            </PageSection>

            <PageSection spacious tone="tint" labelledBy="principles-heading">
                <div className="grid items-start gap-8 md:grid-cols-2 lg:gap-16">
                    <div>
                        <h2 id="principles-heading" className="text-section-heading text-balance">
                            {about.principlesHeading}
                        </h2>
                        <p className="mt-4 text-body text-pretty text-ink">{approach}</p>
                        {[about.vision, about.mission].map((statement) => (
                            <div key={statement.label} className="mt-6">
                                <h3 className="text-card-heading text-emerald-dark">{statement.label}</h3>
                                <p className="mt-2 text-body text-pretty text-ink">{statement.text}</p>
                            </div>
                        ))}
                    </div>
                    <dl aria-label={about.valueColumn} className="divide-y divide-border">
                        {about.values.map((item) => (
                            <div key={item.value} className="py-4 first:pt-0 last:pb-0">
                                <dt className="text-body font-bold text-ink">{item.value}</dt>
                                <dd className="mt-1 text-body text-pretty text-ink-muted">{item.description}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            </PageSection>

            <PageSection spacious labelledBy="leadership-heading">
                <h2 id="leadership-heading" className="text-section-heading text-balance">
                    {about.leadershipHeading}
                </h2>
                <ul role="list" className="mt-6 grid gap-6 md:grid-cols-2 lg:gap-16">
                    {about.leaders.map((leader) => (
                        <li key={leader.name} className="flex items-start gap-4">
                            <span
                                aria-hidden="true"
                                className="flex size-12 shrink-0 items-center justify-center rounded-md bg-sky-tint text-card-heading text-ink"
                            >
                                {leader.name
                                    .split(' ')
                                    .map((word) => word[0])
                                    .join('')}
                            </span>
                            <div>
                                <h3 className="text-card-heading">{leader.name}</h3>
                                <p className="mt-1 text-body text-emerald-dark">{leader.role}</p>
                                <p className="mt-2 text-body text-pretty text-ink-muted">{leader.description}</p>
                            </div>
                        </li>
                    ))}
                </ul>
                <div className="mt-8 flex flex-col gap-4 border-t border-border pt-6 md:flex-row md:items-center md:justify-between md:gap-8">
                    <p className="max-w-2xl text-body text-pretty text-ink">{about.team}</p>
                    <div className="shrink-0">
                        <ButtonLink href={route('contact')}>{collateralLoans.button}</ButtonLink>
                    </div>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
