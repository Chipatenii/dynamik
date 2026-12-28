import { Building2, Calculator, Wallet } from 'lucide-react';
import { ButtonLink } from '@/components/button-link';
import { FactList } from '@/components/fact-list';
import { LoanEstimator } from '@/components/loan-estimator';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { ProductComparison } from '@/components/product-option';
import { pageNames, salaryAdvances } from '@/content/site';
import { comparisonText, estimatorText } from '@/content/ui';
import PublicLayout from '@/layouts/public-layout';
import { useLoanEstimate } from '@/lib/use-loan-estimate';

type Props = {
    estimator: {
        earliestDate: string;
        latestDate: string;
        maxTenureMonths: number;
    };
};

const options = salaryAdvances.options.map((option, index) => ({
    ...option,
    icon: index === 0 ? Building2 : Wallet,
    label: index === 0 ? comparisonText.payroll : comparisonText.direct,
    details: [
        { label: salaryAdvances.howYouRepayLabel, value: option.howYouRepay },
        { label: salaryAdvances.tenureLabel, value: option.tenure },
    ],
}));

export default function SalaryAdvances({ estimator }: Props) {
    const model = useLoanEstimate();
    return (
        <PublicLayout title={pageNames.salaryAdvances}>
            <PageIntro
                layout="compact"
                pageName={pageNames.salaryAdvances}
                heading={salaryAdvances.heading}
                image="/images/salary-advance.webp"
                actions={
                    <>
                        <ButtonLink href="#loan-estimator">
                            <Calculator aria-hidden="true" className="size-4 shrink-0" />
                            {comparisonText.estimate}
                        </ButtonLink>
                        <ButtonLink href={route('borrower.register')} variant="text">
                            {salaryAdvances.button}
                        </ButtonLink>
                    </>
                }
            >
                <p>{salaryAdvances.text}</p>
            </PageIntro>

            <PageSection spacious>
                <div className="mb-8">
                    <FactList facts={salaryAdvances.facts} compact />
                </div>
                <ProductComparison
                    label={salaryAdvances.howYouRepayLabel}
                    options={options}
                    selected={model.data.repayment_type === 'payroll' ? 0 : 1}
                    onSelect={(index) => {
                        model.edit('repayment_type', index === 0 ? 'payroll' : 'direct');
                    }}
                />
            </PageSection>

            <PageSection spacious tone="tint" id="loan-estimator" labelledBy="loan-estimator-heading">
                <h2 id="loan-estimator-heading" className="text-section-heading text-ink">
                    {estimatorText.heading}
                </h2>
                <div className="mt-6">
                    <LoanEstimator model={model} {...estimator} />
                </div>
            </PageSection>
        </PublicLayout>
    );
}
