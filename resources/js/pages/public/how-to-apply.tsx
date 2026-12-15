import { ButtonLink } from '@/components/button-link';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { registerText } from '@/content/borrower';
import { howToApply, pageNames, salaryAdvances } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

export default function HowToApply() {
    return (
        <PublicLayout title={pageNames.howToApply}>
            <PageIntro
                pageName={pageNames.howToApply}
                heading={howToApply.heading}
                image="/images/how-to-apply.webp"
                actions={
                    <>
                        <ButtonLink href={route('borrower.register')}>{howToApply.button}</ButtonLink>
                        <ButtonLink href={route('borrower.login')} variant="secondary">
                            {registerText.loginLink}
                        </ButtonLink>
                    </>
                }
            >
                <p>{salaryAdvances.text}</p>
            </PageIntro>

            <PageSection>
                <ol
                    role="list"
                    aria-label={pageNames.howToApply}
                    className="mx-auto grid max-w-2xl lg:max-w-none lg:grid-cols-5"
                >
                    {howToApply.steps.map((step, index) => (
                        <li
                            key={step.title}
                            className="relative flex gap-4 pb-6 last:pb-0 lg:row-span-3 lg:grid lg:grid-rows-subgrid lg:pr-6 lg:pb-0 lg:last:pr-0"
                        >
                            {index < howToApply.steps.length - 1 && (
                                <span
                                    aria-hidden="true"
                                    className="absolute top-12 bottom-0 left-6 w-px bg-border lg:top-6 lg:right-0 lg:bottom-auto lg:left-12 lg:h-px lg:w-auto"
                                />
                            )}
                            <span
                                aria-hidden="true"
                                className="flex size-12 shrink-0 items-center justify-center rounded-md bg-emerald-tint text-section-heading text-emerald-dark tabular-nums"
                            >
                                {index + 1}
                            </span>
                            <div className="pt-2 lg:row-span-2 lg:grid lg:grid-rows-subgrid lg:gap-2 lg:pt-0">
                                <h2 className="text-card-heading text-ink">{step.title}</h2>
                                <p className="mt-2 text-body text-pretty text-ink-muted lg:mt-0">{step.text}</p>
                            </div>
                        </li>
                    ))}
                </ol>
            </PageSection>
        </PublicLayout>
    );
}
