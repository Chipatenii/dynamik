import { ChevronDown } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { about, collateralLoans, pageNames, responsibleLending } from '@/content/site';
import { lendingQuestions } from '@/content/ui';
import PublicLayout from '@/layouts/public-layout';

const questions = [
    lendingQuestions.assessment,
    lendingQuestions.identity,
    lendingQuestions.data,
    lendingQuestions.collections,
];

export default function ResponsibleLending() {
    return (
        <PublicLayout title={pageNames.responsibleLending}>
            <PageIntro
                groupPhoto
                tone="sky"
                layout="compact"
                pageName={pageNames.responsibleLending}
                heading={responsibleLending.heading}
                image="/images/responsible-lending.webp"
            >
                <p>{about.company[2]}</p>
            </PageIntro>

            <PageSection spacious>
                <div className="mx-auto max-w-3xl">
                    {responsibleLending.commitments.map((commitment, index) => (
                        <details key={commitment.title} open={index === 0} className="group border-b border-border">
                            <summary className="flex min-h-11 list-none items-center justify-between gap-4 rounded-sm py-6 text-card-heading text-ink group-open:text-emerald-dark hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald">
                                {questions[index] ?? commitment.title}
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-5 shrink-0 group-open:rotate-180 motion-safe:transition-transform motion-safe:duration-200"
                                />
                            </summary>
                            <div className="public-reveal pb-6">
                                <h2 className="text-body font-bold text-ink">{commitment.title}</h2>
                                <p className="mt-2 max-w-2xl text-body text-pretty text-ink-muted">{commitment.text}</p>
                            </div>
                        </details>
                    ))}
                    <div className="mt-8">
                        <ButtonLink href={route('contact')}>{collateralLoans.button}</ButtonLink>
                    </div>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
