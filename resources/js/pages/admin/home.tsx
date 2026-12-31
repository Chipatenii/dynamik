import { Link, usePage } from '@inertiajs/react';
import { Building2, FileSearch, Files, KeyRound, ShieldAlert, Wallet } from 'lucide-react';
import { WorkQueue, QueueRow, type QueueItem } from '@/components/work-queue';
import { ButtonLink } from '@/components/button-link';
import type { ReactNode } from 'react';
import { StatusMessage } from '@/components/form/status-message';

import { accountsText, activityText, adminHomeText, pricingText, adminNavText, advancesText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { AccountStatus } from '@/types/kyc';

type Props = {
    // Each panel is null when the staff member's role cannot open the page behind it.
    payoutsWaiting: number | null;
    applicationsWaiting: number | null;
    advancesWaiting: number | null;
    reviews: { id: number; name: string; employer: string; failed: (keyof typeof advancesText.rule)[] }[] | null;
    accounts: { kycWaiting: number; byStatus: Record<AccountStatus, number> } | null;
    employers: { active: number; withoutUsers: number; usersWithoutTwoFactor: number } | null;
    staffWithoutTwoFactor: number | null;
    pricing: {
        applicationFee: string;
        serviceFee: string;
        interest: string;
        limitShare: string;
        minAmount: string;
        effectiveFrom: string;
    } | null;
    activity: { id: number; when: string | null; who: string | null; event: string; subject: string | null }[] | null;
};

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';
const textLink =
    'inline-flex min-h-11 items-center text-body text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';
const statuses: AccountStatus[] = ['pending_lender', 'pending_employer', 'active', 'suspended', 'left', 'rejected'];

function Section({ id, heading, children }: { id: string; heading: string; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className="space-y-4">
            <h2 id={id} className="text-section-heading text-ink">
                {heading}
            </h2>
            {children}
        </section>
    );
}

// The staff home (PHASES.md P1-08 and P1-09): the work waiting, the borrower accounts by
// status, employer and login checks, the pricing in force and the latest activity, each
// shown only to roles that can open the page behind it.
export default function AdminHome({
    payoutsWaiting,
    applicationsWaiting,
    advancesWaiting,
    reviews,
    accounts,
    employers,
    staffWithoutTwoFactor,
    pricing,
    activity,
}: Props) {
    const { staff } = usePage().props;
    const permissions = staff?.permissions ?? [];
    const items: QueueItem[] = [];
    if (payoutsWaiting !== null)
        items.push({
            label: adminHomeText.accounts,
            count: payoutsWaiting,
            icon: Wallet,
            href: route('admin.payouts.index'),
            action: adminHomeText.openPayouts,
            body: <p className="text-body text-ink">{adminHomeText.payoutHelp}</p>,
        });
    if (advancesWaiting !== null)
        items.push({
            label: adminHomeText.reviews,
            count: advancesWaiting,
            hasPreview: true,
            icon: Files,
            href: route('admin.advances.index', { status: 'officer_review' }),
            action: adminHomeText.allReviews,
            body: (
                <>
                    <p className="text-body text-ink-muted">{adminHomeText.reviewHelp}</p>
                    <ul className="divide-y divide-border">
                        {reviews?.map((review, index) => (
                            <QueueRow
                                key={review.id}
                                primary={index === 0}
                                name={review.name}
                                detail={
                                    <>
                                        <p>{review.employer}</p>
                                        {review.failed.length > 0 && (
                                            <p className="font-semibold text-warning">
                                                {review.failed.map((key) => advancesText.rule[key]).join(', ')}
                                            </p>
                                        )}
                                    </>
                                }
                                action={adminHomeText.openReview}
                                href={route('admin.advances.show', review.id)}
                            />
                        ))}
                    </ul>
                </>
            ),
        });
    if (applicationsWaiting !== null)
        items.push({
            label: adminNavText.employerApplications,
            count: applicationsWaiting,
            icon: Building2,
            href: route('admin.employer-applications.index'),
            action: adminHomeText.openApplications,
        });
    if (accounts !== null && permissions.includes('review kyc'))
        items.push({
            label: adminHomeText.kycHeading,
            count: accounts.kycWaiting,
            icon: FileSearch,
            href: route('admin.kyc.index'),
            action: adminHomeText.kycButton,
        });
    if (employers !== null)
        items.push({
            label: adminHomeText.employersWithoutUsers,
            count: employers.withoutUsers,
            icon: ShieldAlert,
            action: adminHomeText.employerAction,
            href: route('admin.employers.index'),
        });
    if (staffWithoutTwoFactor !== null)
        items.push({
            label: adminHomeText.staffWithoutTwoFactor,
            count: staffWithoutTwoFactor,
            icon: KeyRound,
            action: adminHomeText.staffAction,
            href: route('admin.staff.index'),
        });

    return (
        <AdminLayout title={adminHomeText.heading}>
            <div className="space-y-8">
                <div className="space-y-2">
                    <h1 className="text-page-title text-ink">{adminHomeText.heading}</h1>
                    {staff !== null && (
                        <p className="text-body wrap-anywhere text-ink">{`${adminHomeText.welcome} ${staff.name}`}</p>
                    )}
                </div>
                <StatusMessage />

                <WorkQueue heading={adminHomeText.attention} empty={adminHomeText.quiet} items={items} />
                {items.length === 0 &&
                    !permissions.includes('view reports') &&
                    accounts === null &&
                    pricing === null &&
                    activity === null && <p className={panel}>{adminHomeText.noAccess}</p>}
                {employers !== null && (
                    <Section id="team" heading={adminHomeText.team}>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className={panel}>
                                <p className="text-body text-ink">{adminHomeText.activeEmployers}</p>
                                <p className="text-amount text-ink">{employers.active}</p>
                                <Link href={route('admin.employers.index')} className={textLink}>
                                    {adminHomeText.employerUsersWithoutTwoFactor} ({employers.usersWithoutTwoFactor})
                                </Link>
                            </div>
                            {accounts !== null && !permissions.includes('review kyc') && (
                                <div className={panel}>
                                    <p className="text-body text-ink">{adminHomeText.kycHeading}</p>
                                    <p className="text-amount text-ink">{accounts.kycWaiting}</p>
                                    <Link href={route('admin.kyc.index')} className={textLink}>
                                        {adminHomeText.viewDocs}
                                    </Link>
                                </div>
                            )}
                        </div>
                    </Section>
                )}
                {(permissions.includes('view advances') || permissions.includes('view reports')) && (
                    <div className="flex flex-wrap gap-3">
                        {permissions.includes('view advances') && (
                            <ButtonLink variant="secondary" href={route('admin.advances.index')}>
                                {adminHomeText.openAdvances}
                            </ButtonLink>
                        )}
                        {permissions.includes('view reports') && (
                            <ButtonLink
                                variant={items.length === 0 ? 'primary' : 'secondary'}
                                href={route('admin.reports.index')}
                            >
                                {adminHomeText.viewReports}
                            </ButtonLink>
                        )}
                    </div>
                )}
                {accounts !== null && (
                    <details className={panel}>
                        <summary className="cursor-pointer py-2 text-card-heading text-ink">
                            {adminHomeText.overview}
                        </summary>
                        <ul className="mt-3 grid gap-x-6 md:grid-cols-2">
                            {statuses.map((status) => (
                                <li key={status} className="border-t border-border">
                                    <Link
                                        href={route('admin.accounts.index', { status })}
                                        className="flex min-h-12 items-center justify-between gap-3 py-2 text-body text-emerald-dark hover:underline"
                                    >
                                        {accountsText.status[status]}
                                        <strong className="text-ink tabular-nums">{accounts.byStatus[status]}</strong>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
                {(pricing !== null || activity !== null) && (
                    <div className="grid items-start gap-6 xl:grid-cols-2">
                        {pricing !== null && (
                            <section aria-labelledby="pricing-heading" className={`${panel} space-y-4`}>
                                <h2 id="pricing-heading" className="text-card-heading text-ink">
                                    {adminHomeText.pricingHeading}
                                </h2>
                                <dl className="grid gap-4 sm:grid-cols-2">
                                    {[
                                        [pricingText.applicationFeeColumn, pricing.applicationFee],
                                        [pricingText.serviceFeeColumn, pricing.serviceFee],
                                        [pricingText.interestColumn, pricing.interest],
                                        [
                                            pricingText.limitColumn,
                                            [pricing.limitShare, pricingText.limitUnit].join(' '),
                                        ],
                                        [pricingText.minimumColumn, pricing.minAmount],
                                        [pricingText.fromColumn, pricing.effectiveFrom],
                                    ].map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-caption text-ink-muted">{label}</dt>
                                            <dd className="text-body text-ink tabular-nums">{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                                <Link href={route('admin.pricing.index')} className={textLink}>
                                    {adminHomeText.pricingLink}
                                </Link>
                            </section>
                        )}

                        {activity !== null && (
                            <section aria-labelledby="activity-heading" className={`${panel} space-y-4`}>
                                <h2 id="activity-heading" className="text-card-heading text-ink">
                                    {adminHomeText.activityHeading}
                                </h2>
                                {activity.length === 0 ? (
                                    <p className="text-body text-ink">{activityText.empty}</p>
                                ) : (
                                    <ul className="divide-y divide-border">
                                        {activity.map((row) => (
                                            <li
                                                key={row.id}
                                                className="flex flex-col gap-1 py-3 sm:flex-row sm:justify-between sm:gap-4"
                                            >
                                                <div className="min-w-0">
                                                    <p className="text-body wrap-anywhere text-ink">
                                                        {row.who ?? activityText.system}
                                                    </p>
                                                    <p className="text-caption wrap-anywhere text-ink-muted">
                                                        {[row.event, row.subject].filter(Boolean).join(' ')}
                                                    </p>
                                                </div>
                                                <p className="text-caption text-ink-muted tabular-nums">{row.when}</p>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <Link href={route('admin.activity.index')} className={textLink}>
                                    {adminHomeText.activityLink}
                                </Link>
                            </section>
                        )}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
