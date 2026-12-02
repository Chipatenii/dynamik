import { Building2, CalendarCheck, ClipboardCheck, UserRoundPlus, Wallet } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { howToApply, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

const stepIcons = [UserRoundPlus, Building2, ClipboardCheck, Wallet, CalendarCheck];

export default function HowToApply() {
    return (
        <PublicLayout title={pageNames.howToApply}>
            <PageIntro pageName={pageNames.howToApply} heading={howToApply.heading} image="/images/how-to-apply.webp" />

            <PageSection tone="surface">
                {/* role="list" keeps the list announced in Safari, which drops it when markers are hidden. */}
                <ol role="list" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {howToApply.steps.map((step, index) => {
                        const Icon = stepIcons[index];

                        return (
                            <li
                                key={step.title}
                                className="rounded-lg border border-border bg-white p-4 hover:border-emerald motion-safe:transition-[translate,border-color] motion-safe:duration-200 motion-safe:hover:-translate-y-0.5 sm:p-6"
                            >
                                <div aria-hidden="true" className="mb-4 flex items-start justify-between gap-4">
                                    {Icon && (
                                        <span className="flex size-11 items-center justify-center rounded-md bg-emerald-tint text-emerald-dark">
                                            <Icon className="size-5" />
                                        </span>
                                    )}
                                    <span className="rounded-sm bg-sky-tint px-2 py-1 text-caption text-ink-muted tabular-nums">
                                        {index + 1}
                                    </span>
                                </div>
                                <h2 className="text-card-heading text-ink">{step.title}</h2>
                                <p className="mt-2 text-body text-ink">{step.text}</p>
                            </li>
                        );
                    })}
                </ol>

                <div className="mt-8">
                    <ButtonLink href={route('borrower.register')}>{howToApply.button}</ButtonLink>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
