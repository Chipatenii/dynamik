import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { Pager } from '@/components/pager';
import { deductionsText, kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/pagination';

type Row = { id: number; employer: string; payday: string; lines: number; total: string | null };

// Each payroll employer's deduction lists (PHASES.md P1-C5).
export default function Deductions({ schedules }: { schedules: Paginated<Row> }) {
    return (
        <AdminLayout title={deductionsText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{deductionsText.heading}</h1>
                <p className="text-body text-ink">{deductionsText.intro}</p>
                {schedules.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {deductionsText.empty}
                    </p>
                ) : (
                    <ResponsiveTable
                        rows={schedules.data}
                        rowKey={(row) => row.id}
                        columns={[
                            { heading: deductionsText.employerColumn, format: 'title', render: (row) => row.employer },
                            { heading: deductionsText.paydayColumn, format: 'date', render: (row) => row.payday },
                            { heading: deductionsText.linesColumn, format: 'number', render: (row) => row.lines },
                            { heading: deductionsText.totalColumn, format: 'number', render: (row) => row.total },
                            {
                                heading: kycReviewText.actionColumn,
                                format: 'action',
                                render: (row) => (
                                    <RecordLink href={route('admin.deductions.show', row.id)}>
                                        {deductionsText.openLink}
                                    </RecordLink>
                                ),
                            },
                        ]}
                    />
                )}
                <Pager
                    previous={schedules.prev_page_url}
                    next={schedules.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
