import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { StatusFilter } from '@/components/status-filter';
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
    return (
        <AdminLayout title={advancesText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{advancesText.heading}</h1>
                <p className="text-body text-ink">{advancesText.intro}</p>
                <StatusMessage />
                <StatusFilter
                    options={[null, ...filters].map((value) => ({
                        label: value === null ? advancesText.allStatuses : advancesText.status[value],
                        selected: current === value,
                        href: route('admin.advances.index', value === null ? {} : { status: value }),
                    }))}
                />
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
