import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { about, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

export default function About() {
    return (
        <PublicLayout title={pageNames.about}>
            <PageIntro pageName={pageNames.about} heading={about.companyHeading} image="/images/about-team.webp">
                {about.company.map((paragraph) => (
                    <p key={paragraph}>{paragraph}</p>
                ))}
            </PageIntro>

            <PageSection tone="surface" labelledBy="principles-heading">
                <h2 id="principles-heading" className="text-section-heading text-ink">
                    {about.principlesHeading}
                </h2>

                <div className="mt-8 grid gap-6 md:grid-cols-2">
                    {[about.vision, about.mission].map((statement) => (
                        <div key={statement.label} className="rounded-md border border-border bg-white p-6">
                            <h3 className="text-card-heading text-ink">{statement.label}</h3>
                            <p className="mt-3 text-body text-ink">{statement.text}</p>
                        </div>
                    ))}
                </div>

                <div className="mt-8 overflow-x-auto rounded-md border border-border bg-white">
                    <table className="w-full text-left text-body text-ink">
                        <thead>
                            <tr className="border-b border-border">
                                <th scope="col" className="px-6 py-3 font-semibold">
                                    {about.valueColumn}
                                </th>
                                <th scope="col" className="px-6 py-3 font-semibold">
                                    {about.descriptionColumn}
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {about.values.map((row) => (
                                <tr key={row.value}>
                                    <th scope="row" className="px-6 py-3 align-top font-semibold">
                                        {row.value}
                                    </th>
                                    <td className="px-6 py-3">{row.description}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </PageSection>

            <PageSection labelledBy="leadership-heading">
                <h2 id="leadership-heading" className="text-section-heading text-ink">
                    {about.leadershipHeading}
                </h2>
                <ul className="mt-8 grid gap-6 md:grid-cols-2">
                    {about.leaders.map((leader) => (
                        <li key={leader.name} className="rounded-md border border-border bg-white p-6">
                            <h3 className="text-card-heading text-ink">{leader.name}</h3>
                            <p className="mt-1 text-body text-ink-muted">{leader.role}</p>
                            <p className="mt-3 text-body text-ink">{leader.description}</p>
                        </li>
                    ))}
                </ul>
                <p className="mt-8 max-w-2xl text-body text-ink">{about.team}</p>
            </PageSection>
        </PublicLayout>
    );
}
