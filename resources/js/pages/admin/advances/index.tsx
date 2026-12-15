import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { Link } from '@inertiajs/react';
import { StatusMessage } from '@/components/form/status-message';
import { Pager } from '@/components/pager';
import { StatusBadge } from '@/components/status-badge';
import { advancesText, kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import { type AdvanceStatus, type AdvanceSummary, advanceStatusTone } from '@/types/advance';
import type { Paginated } from '@/types/pagination';

type Row = AdvanceSummary & { name: string; employer: string };

const filters: AdvanceStatus[] = [
    'officer_review',
    'offered',
    'accepted',
    'paying_out',
    'payout_failed',
    'active',
    'declined',
    'expired',
    'withdrawn',
];

// Every advance for staff (PHASES.md P1-C6, SYSTEM_DESIGN.md section 6.2).
export default function Advances({
    filter: current,
    advances,
}: {
    filter: AdvanceStatus | null;
    advances: Paginated<Row>;
}) {
    const filter = (value: AdvanceStatus | null, label: string) => (
        <Link
            key={label}
            href={route('admin.advances.index', value === null ? {} : { status: value })}
            aria-current={current === value ? 'page' : undefined}
            className={`inline-flex min-h-11 items-center rounded-md border px-4 text-body focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                current === value ? 'border-emerald bg-emerald-tint text-ink' : 'border-border bg-white text-ink'
            }`}
        >
            {label}
        </Link>
    );

    return (
        <AdminLayout title={advancesText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{advancesText.heading}</h1>
                <p className="text-body text-ink">{advancesText.intro}</p>
                <StatusMessage />
                <nav className="flex flex-wrap gap-3">
                    {filter(null, advancesText.allStatuses)}
                    {filters.map((value) => filter(value, advancesText.status[value]))}
                </nav>
                {advances.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {advancesText.empty}
                    </p>
                ) : (
                    <ResponsiveTable
                        rows={advances.data}
                        rowKey={(row) => row.id}
                        columns={[
                            {
                                heading: advancesText.nameColumn,
                                format: 'title',
                                render: (row) => (
                                    <>
                                        <p>{row.name}</p>
                                        <p className="text-caption font-normal text-ink-muted">{row.employer}</p>
                                    </>
                                ),
                            },
                            { heading: advancesText.amountColumn, format: 'number', render: (row) => row.amount },
                            {
                                heading: advancesText.termColumn,
                                render: (row) =>
                                    row.months !== null
                                        ? `${String(row.months)} ${row.months === 1 ? advancesText.month : advancesText.months}`
                                        : `${advancesText.repayOn} ${row.repaymentDate ?? ''}`,
                            },
                            {
                                heading: advancesText.statusColumn,
                                render: (row) => (
                                    <StatusBadge tone={advanceStatusTone[row.status]}>
                                        {advancesText.status[row.status]}
                                    </StatusBadge>
                                ),
                            },
                            { heading: advancesText.appliedColumn, format: 'date', render: (row) => row.appliedOn },
                            {
                                heading: advancesText.actionColumn,
                                format: 'action',
                                render: (row) => (
                                    <RecordLink href={route('admin.advances.show', row.id)}>
                                        {advancesText.openLink}
                                    </RecordLink>
                                ),
                            },
                        ]}
                    />
                )}
                <Pager
                    previous={advances.prev_page_url}
                    next={advances.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
