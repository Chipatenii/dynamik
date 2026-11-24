import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { howToApply, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';
import { registerUrl } from '@/lib/links';

export default function HowToApply() {
    return (
        <PublicLayout title={pageNames.howToApply}>
            <PageIntro pageName={pageNames.howToApply} heading={howToApply.heading} />

            <PageSection tone="surface">
                {/* role="list" keeps the list announced in Safari, which drops it when markers are hidden. */}
                <ol role="list" className="max-w-3xl space-y-4">
                    {howToApply.steps.map((step, index) => (
                        <li key={step.title} className="flex gap-4 rounded-md border border-border bg-white p-6">
                            <span
                                aria-hidden="true"
                                className="flex size-11 shrink-0 items-center justify-center rounded-md bg-emerald text-body font-bold text-white tabular-nums"
                            >
                                {index + 1}
                            </span>
                            <div>
                                <p className="text-body font-bold text-ink">{step.title}</p>
                                <p className="mt-1 text-body text-ink">{step.text}</p>
                            </div>
                        </li>
                    ))}
                </ol>

                <div className="mt-8">
                    {/* Registration is built in P1-05. Until then this link shows the 404 page. */}
                    <ButtonLink href={registerUrl} fullPageLoad>
                        {howToApply.button}
                    </ButtonLink>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
