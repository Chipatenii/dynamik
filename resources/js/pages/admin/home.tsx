import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CircleCheck,
    CirclePause,
    CircleX,
    FileSearch,
    Hourglass,
    KeyRound,
    ShieldAlert,
    UserCheck,
    UserMinus,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { StatusMessage } from '@/components/form/status-message';
import { StatTile } from '@/components/stat-tile';
import { accountsText, activityText, adminHomeText, pricingText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { AccountStatus } from '@/types/kyc';

type Props = {
    // Each panel is null when the staff member's role cannot open the page behind it.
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
const tileGrid = 'grid grid-cols-2 gap-4 xl:grid-cols-3';

// The order and icons of the account tiles. Waiting accounts come first, as they need someone.
const accountTiles: { status: AccountStatus; icon: typeof Hourglass; attention: boolean }[] = [
    { status: 'pending_lender', icon: UserCheck, attention: true },
    { status: 'pending_employer', icon: Hourglass, attention: false },
    { status: 'active', icon: CircleCheck, attention: false },
    { status: 'suspended', icon: CirclePause, attention: false },
    { status: 'left', icon: UserMinus, attention: false },
    { status: 'rejected', icon: CircleX, attention: false },
];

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
export default function AdminHome({ accounts, employers, staffWithoutTwoFactor, pricing, activity }: Props) {
    const { staff } = usePage().props;
    const nothing =
        accounts === null &&
        employers === null &&
        staffWithoutTwoFactor === null &&
        pricing === null &&
        activity === null;

    return (
        <AdminLayout title={adminHomeText.heading}>
            <div className="space-y-10">
                <div className="space-y-2">
                    <h1 className="text-page-title text-ink">{adminHomeText.heading}</h1>
                    {staff !== null && (
                        <p className="text-body wrap-anywhere text-ink">{`${adminHomeText.welcome} ${staff.name}`}</p>
                    )}
                </div>
                <StatusMessage />

                {nothing && <p className={`max-w-2xl ${panel} text-body text-ink`}>{adminHomeText.noAccess}</p>}

                {accounts !== null && (
                    <Section id="accounts-heading" heading={adminHomeText.accountsHeading}>
                        <ul className={tileGrid}>
                            <li>
                                <StatTile
                                    label={adminHomeText.kycHeading}
                                    value={accounts.kycWaiting}
                                    icon={FileSearch}
                                    href={route('admin.kyc.index')}
                                    attention
                                />
                            </li>
                            {accountTiles.map(({ status, icon, attention }) => (
                                <li key={status}>
                                    <StatTile
                                        label={accountsText.status[status]}
                                        value={accounts.byStatus[status]}
                                        icon={icon}
                                        href={route('admin.accounts.index', { status })}
                                        attention={attention}
                                    />
                                </li>
                            ))}
                        </ul>
                    </Section>
                )}

                {(employers !== null || staffWithoutTwoFactor !== null) && (
                    <div className="grid gap-10 xl:grid-cols-2">
                        {employers !== null && (
                            <Section id="employers-heading" heading={adminHomeText.employersHeading}>
                                <ul className="grid grid-cols-2 gap-4">
                                    <li>
                                        <StatTile
                                            label={adminHomeText.activeEmployers}
                                            value={employers.active}
                                            icon={Building2}
                                            href={route('admin.employers.index')}
                                        />
                                    </li>
                                    <li>
                                        <StatTile
                                            label={adminHomeText.employersWithoutUsers}
                                            value={employers.withoutUsers}
                                            icon={ShieldAlert}
                                            href={route('admin.employers.index')}
                                            attention
                                        />
                                    </li>
                                </ul>
                            </Section>
                        )}
                        <Section id="two-factor-heading" heading={adminHomeText.twoFactorHeading}>
                            <ul className="grid grid-cols-2 gap-4">
                                {staffWithoutTwoFactor !== null && (
                                    <li>
                                        <StatTile
                                            label={adminHomeText.staffWithoutTwoFactor}
                                            value={staffWithoutTwoFactor}
                                            icon={KeyRound}
                                            href={route('admin.staff.index')}
                                            attention
                                        />
                                    </li>
                                )}
                                {employers !== null && (
                                    <li>
                                        <StatTile
                                            label={adminHomeText.employerUsersWithoutTwoFactor}
                                            value={employers.usersWithoutTwoFactor}
                                            icon={KeyRound}
                                            href={route('admin.employers.index')}
                                            attention
                                        />
                                    </li>
                                )}
                            </ul>
                        </Section>
                    </div>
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
