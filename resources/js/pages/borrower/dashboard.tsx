import { ButtonLink } from '@/components/button-link';
import { PageSection } from '@/components/page-section';
import { StatusBadge } from '@/components/status-badge';
import { accountText, dashboardText } from '@/content/borrower';
import { kycPanelText, kycStatusText } from '@/content/kyc';
import BorrowerLayout from '@/layouts/borrower-layout';
import { type AccountStatus, accountStatusTone, type KycStatus, kycStatusTone } from '@/types/kyc';

type Props = {
    account: {
        name: string;
        phone: string | null;
        employer: string | null;
        employeeNumber: string | null;
        status: AccountStatus;
        reason: string | null;
    };
    kycStatus: KycStatus;
};

const panel = 'rounded-lg border border-border bg-white p-6';

// The borrower's home in the app (PHASES.md P1-07). Phase 2 adds the outstanding balance and
// next repayment at the top, as BRAND_UI.md section 5 asks.
export default function Dashboard({ account, kycStatus }: Props) {
    return (
        <BorrowerLayout title={dashboardText.heading}>
            <PageSection tone="surface">
                <div className="mx-auto max-w-3xl space-y-6">
                    <h1 className="text-page-title text-ink">{dashboardText.heading}</h1>
                    <p className={`${panel} text-body text-ink`}>{dashboardText.empty}</p>

                    <section aria-labelledby="documents-heading" className={`${panel} space-y-4`}>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 id="documents-heading" className="text-card-heading text-ink">
                                {kycPanelText.heading}
                            </h2>
                            <StatusBadge tone={kycStatusTone[kycStatus]}>{kycStatusText.label[kycStatus]}</StatusBadge>
                        </div>
                        <p className="text-body text-ink">{kycPanelText.message[kycStatus]}</p>
                        <ButtonLink
                            href={route('borrower.documents.index')}
                            variant={
                                kycStatus === 'not_submitted' || kycStatus === 'rejected' ? 'primary' : 'secondary'
                            }
                        >
                            {kycPanelText.button[kycStatus]}
                        </ButtonLink>
                    </section>

                    <section aria-labelledby="account-heading" className={panel}>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 id="account-heading" className="text-card-heading text-ink">
                                {accountText.heading}
                            </h2>
                            <StatusBadge tone={accountStatusTone[account.status]}>
                                {accountText.status[account.status]}
                            </StatusBadge>
                        </div>
                        <p className="mt-4 text-body text-ink">{accountText.message[account.status]}</p>
                        {account.reason !== null &&
                            (account.status === 'rejected' || account.status === 'suspended') && (
                                <p className="mt-2 text-body text-ink">
                                    <span className="font-semibold">{accountText.reasonLabel}</span> {account.reason}
                                </p>
                            )}
                        <dl className="mt-4 space-y-4">
                            <div>
                                <dt className="text-caption text-ink-muted">{accountText.nameLabel}</dt>
                                <dd className="text-body wrap-anywhere text-ink">{account.name}</dd>
                            </div>
                            {account.employer !== null && (
                                <div>
                                    <dt className="text-caption text-ink-muted">{accountText.employerLabel}</dt>
                                    <dd className="text-body text-ink">{account.employer}</dd>
                                </div>
                            )}
                            {account.employeeNumber !== null && (
                                <div>
                                    <dt className="text-caption text-ink-muted">{accountText.employeeNumberLabel}</dt>
                                    <dd className="text-body text-ink">{account.employeeNumber}</dd>
                                </div>
                            )}
                            {account.phone !== null && (
                                <div>
                                    <dt className="text-caption text-ink-muted">{accountText.phoneLabel}</dt>
                                    <dd className="text-body text-ink tabular-nums">{account.phone}</dd>
                                </div>
                            )}
                        </dl>
                    </section>
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
