import { ButtonLink } from '@/components/button-link';
import { FactList } from '@/components/fact-list';
import { LoanEstimator } from '@/components/loan-estimator';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { ProductOption } from '@/components/product-option';
import { pageNames, salaryAdvances } from '@/content/site';
import { estimatorText } from '@/content/ui';
import PublicLayout from '@/layouts/public-layout';

type Props = {
    estimator: {
        earliestDate: string;
        latestDate: string;
        maxTenureMonths: number;
    };
};

export default function SalaryAdvances({ estimator }: Props) {
    return (
        <PublicLayout title={pageNames.salaryAdvances}>
            <PageIntro
                pageName={pageNames.salaryAdvances}
                heading={salaryAdvances.heading}
                image="/images/salary-advance.webp"
            >
                <p>{salaryAdvances.text}</p>
            </PageIntro>

            <PageSection tone="surface">
                <FactList facts={salaryAdvances.facts} />

                <div className="mt-6 grid gap-6 md:grid-cols-2">
                    {salaryAdvances.options.map((option) => (
                        <ProductOption
                            key={option.title}
                            title={option.title}
                            details={[
                                { label: salaryAdvances.howYouRepayLabel, value: option.howYouRepay },
                                { label: salaryAdvances.tenureLabel, value: option.tenure },
                            ]}
                            requirementsHeading={option.requirementsHeading}
                            requirements={option.requirements}
                        />
                    ))}
                </div>

                <div className="mt-8">
                    <ButtonLink href={route('borrower.register')}>{salaryAdvances.button}</ButtonLink>
                </div>
            </PageSection>

            <PageSection id="loan-estimator" labelledBy="loan-estimator-heading">
                <h2 id="loan-estimator-heading" className="text-section-heading text-ink">
                    {estimatorText.heading}
                </h2>
                <div className="mt-6 max-w-3xl">
                    <LoanEstimator
                        earliestDate={estimator.earliestDate}
                        latestDate={estimator.latestDate}
                        maxTenureMonths={estimator.maxTenureMonths}
                    />
                </div>
            </PageSection>
        </PublicLayout>
    );
}
