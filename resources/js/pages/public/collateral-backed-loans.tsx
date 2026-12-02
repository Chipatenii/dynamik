import { ButtonLink } from '@/components/button-link';
import { FactList } from '@/components/fact-list';
import { PageIntro } from '@/components/page-intro';
import { PageSection } from '@/components/page-section';
import { ProductOption } from '@/components/product-option';
import { collateralLoans, pageNames } from '@/content/site';
import PublicLayout from '@/layouts/public-layout';

// Information only until Phase 3 (PHASES.md section 3). There is no online application,
// and the button leads to the contact page (CONTENT.md section 5).
export default function CollateralBackedLoans() {
    return (
        <PublicLayout title={pageNames.collateralLoans}>
            <PageIntro
                pageName={pageNames.collateralLoans}
                heading={collateralLoans.heading}
                image="/images/collateral-backed-loans.webp"
            />

            <PageSection tone="surface">
                <FactList facts={collateralLoans.facts} />

                <div className="mt-6 grid gap-6 md:grid-cols-2">
                    {collateralLoans.options.map((option) => (
                        <ProductOption
                            key={option.title}
                            title={option.title}
                            details={[
                                { label: collateralLoans.purposeLabel, value: option.purpose },
                                { label: collateralLoans.securityLabel, value: option.security },
                                { label: collateralLoans.tenureLabel, value: option.tenure },
                            ]}
                            requirementsHeading={option.requirementsHeading}
                            requirements={option.requirements}
                        />
                    ))}
                </div>
            </PageSection>

            <PageSection>
                <div className="max-w-3xl rounded-lg bg-sky-tint p-6 md:p-8">
                    <p className="text-body text-ink">
                        <span className="font-bold">{collateralLoans.securedCreditLabel}</span>
                    </p>
                    <p className="mt-2 text-body text-ink">{collateralLoans.securedCredit}</p>
                    <div className="mt-6">
                        <ButtonLink href={route('contact')}>{collateralLoans.button}</ButtonLink>
                    </div>
                </div>
            </PageSection>
        </PublicLayout>
    );
}
