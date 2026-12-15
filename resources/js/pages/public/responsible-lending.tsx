import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { pageNames, responsibleLending } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

export default function ResponsibleLending() {
    return (
        <PublicLayout title={pageNames.responsibleLending}>
            <PageIntro
                pageName={pageNames.responsibleLending}
                heading={responsibleLending.heading}
                image="/images/responsible-lending.webp"
            />

            <PageSection tone="surface">
                <div className="grid gap-6 md:grid-cols-2">
                    {responsibleLending.commitments.map((commitment) => (
                        <article key={commitment.title} className="rounded-md border border-border bg-white p-4 md:p-6">
                            <h2 className="text-card-heading text-ink">{commitment.title}</h2>
                            <p className="mt-3 text-body text-ink">{commitment.text}</p>
                        </article>
                    ))}
                </div>
            </PageSection>
        </PublicLayout>
    );
}
