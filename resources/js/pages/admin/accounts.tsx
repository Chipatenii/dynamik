import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { Link } from '@inertiajs/react';
import { StatusMessage } from '@/components/form/status-message';
import { Pager } from '@/components/pager';
import { StatusBadge } from '@/components/status-badge';
import { accountsText, kycReviewText } from '@/content/admin';
import { kycStatusText } from '@/content/kyc';
import AdminLayout from '@/layouts/admin-layout';
import { type AccountStatus, accountStatusTone, type KycStatus, kycStatusTone } from '@/types/kyc';
import type { Paginated } from '@/types/pagination';

type Row = {
    id: number;
    name: string;
    phone: string | null;
    employer: string | null;
    employeeNumber: string | null;
    accountStatus: AccountStatus;
    kycStatus: KycStatus;
    registeredOn: string | null;
};

const statuses: AccountStatus[] = ['pending_employer', 'pending_lender', 'active', 'rejected', 'suspended'];

// Every borrower account for staff (SYSTEM_DESIGN.md section 6.1, PHASES.md P1-08).
export default function Accounts({
    filter: current,
    borrowers,
}: {
    filter: AccountStatus | null;
    borrowers: Paginated<Row>;
}) {
    const filter = (value: AccountStatus | null, label: string) => (
        <Link
            key={label}
            href={route('admin.accounts.index', value === null ? {} : { status: value })}
            aria-current={current === value ? 'page' : undefined}
            className={`inline-flex min-h-11 items-center rounded-md border px-4 text-body focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                current === value ? 'border-emerald bg-emerald-tint text-ink' : 'border-border bg-white text-ink'
            }`}
        >
            {label}
        </Link>
    );

    return (
        <AdminLayout title={accountsText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{accountsText.heading}</h1>
                <p className="text-body text-ink">{accountsText.intro}</p>
                <StatusMessage />
                <nav className="flex flex-wrap gap-3">
                    {filter(null, accountsText.allStatuses)}
                    {statuses.map((value) => filter(value, accountsText.status[value]))}
                </nav>
                {borrowers.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {accountsText.empty}
                    </p>
                ) : (
                    <ResponsiveTable
                        rows={borrowers.data}
                        rowKey={(row) => row.id}
                        columns={[
                            {
                                heading: accountsText.nameColumn,
                                format: 'title',
                                render: (row) => (
                                    <>
                                        <p>{row.name}</p>
                                        <p className="text-caption font-normal text-ink-muted tabular-nums">
                                            {row.phone}
                                        </p>
                                    </>
                                ),
                            },
                            {
                                heading: accountsText.employerColumn,
                                render: (row) => (
                                    <>
                                        <p>{row.employer}</p>
                                        <p className="text-caption text-ink-muted">{row.employeeNumber}</p>
                                    </>
                                ),
                            },
                            {
                                heading: accountsText.accountColumn,
                                render: (row) => (
                                    <StatusBadge tone={accountStatusTone[row.accountStatus]}>
                                        {accountsText.status[row.accountStatus]}
                                    </StatusBadge>
                                ),
                            },
                            {
                                heading: accountsText.documentsColumn,
                                render: (row) => (
                                    <StatusBadge tone={kycStatusTone[row.kycStatus]}>
                                        {kycStatusText.label[row.kycStatus]}
                                    </StatusBadge>
                                ),
                            },
                            {
                                heading: accountsText.registeredColumn,
                                format: 'date',
                                render: (row) => row.registeredOn,
                            },
                            {
                                heading: accountsText.actionColumn,
                                format: 'action',
                                render: (row) => (
                                    <RecordLink href={route('admin.kyc.show', row.id)}>
                                        {accountsText.openLink}
                                    </RecordLink>
                                ),
                            },
                        ]}
                    />
                )}
                <Pager
                    previous={borrowers.prev_page_url}
                    next={borrowers.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
