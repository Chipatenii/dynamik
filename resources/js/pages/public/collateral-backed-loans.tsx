import { BriefcaseBusiness, UserRound } from 'lucide-react';
import { useState } from 'react';
import { ButtonLink } from '@/components/button-link';
import { FactList } from '@/components/fact-list';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { ProductComparison } from '@/components/product-option';
import { collateralLoans, lendingApproach, pageNames } from '@/content/site';
import { comparisonText } from '@/content/ui';
import PublicLayout from '@/layouts/public-layout';

const options = collateralLoans.options.map((option, index) => ({
    ...option,
    label: index === 0 ? comparisonText.individual : comparisonText.business,
    icon: index === 0 ? UserRound : BriefcaseBusiness,
    details: [
        { label: collateralLoans.purposeLabel, value: option.purpose },
        { label: collateralLoans.securityLabel, value: option.security },
        { label: collateralLoans.tenureLabel, value: option.tenure },
    ],
}));

// Enquiries go to the team. This product has no online application in Phase 1.
export default function CollateralBackedLoans() {
    const [selected, setSelected] = useState(0);
    return (
        <PublicLayout title={pageNames.collateralLoans}>
            <PageIntro
                heading={pageNames.collateralLoans}
                tone="mint"
                image="/images/collateral-backed-loans.webp"
                actions={<ButtonLink href={route('contact')}>{collateralLoans.button}</ButtonLink>}
            >
                <p>{lendingApproach.collateralLoans.text}</p>
            </PageIntro>

            <PageSection spacious>
                <div className="mb-12">
                    <FactList facts={collateralLoans.facts} />
                </div>
                <ProductComparison
                    label={pageNames.collateralLoans}
                    options={options}
                    selected={selected}
                    onSelect={setSelected}
                />
                <div
                    role="region"
                    aria-label={collateralLoans.securedCreditLabel}
                    className="mt-12 flex flex-col gap-4 rounded-lg bg-sky-tint p-6 md:flex-row md:items-center md:justify-between md:gap-8"
                >
                    <div className="max-w-2xl">
                        <h2 className="text-section-heading">{collateralLoans.heading}</h2>
                        <p className="mt-2 text-body text-pretty text-ink">{collateralLoans.securedCredit}</p>
                    </div>
                    <div className="shrink-0">
                        <ButtonLink href={route('contact')}>{collateralLoans.button}</ButtonLink>
                    </div>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
