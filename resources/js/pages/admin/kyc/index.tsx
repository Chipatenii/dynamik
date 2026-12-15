import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { StatusMessage } from '@/components/form/status-message';
import { Pager } from '@/components/pager';
import { kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/pagination';

type QueueRow = {
    id: number;
    name: string;
    phone: string | null;
    employer: string | null;
    waitingSince: string | null;
    pendingCount: number;
};

export default function KycQueue({ borrowers }: { borrowers: Paginated<QueueRow> }) {
    return (
        <AdminLayout title={kycReviewText.queueHeading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{kycReviewText.queueHeading}</h1>
                <p className="text-body text-ink">{kycReviewText.queueIntro}</p>
                <StatusMessage />
                {borrowers.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {kycReviewText.empty}
                    </p>
                ) : (
                    <ResponsiveTable
                        rows={borrowers.data}
                        rowKey={(row) => row.id}
                        columns={[
                            {
                                heading: kycReviewText.nameColumn,
                                format: 'title',
                                render: (row) => (
                                    <>
                                        <p>{row.name}</p>
                                        <p className="text-caption font-normal text-ink-muted">{row.employer}</p>
                                    </>
                                ),
                            },
                            { heading: kycReviewText.phoneColumn, render: (row) => row.phone },
                            { heading: kycReviewText.waitingColumn, format: 'date', render: (row) => row.waitingSince },
                            {
                                heading: kycReviewText.pendingColumn,
                                format: 'number',
                                render: (row) => row.pendingCount,
                            },
                            {
                                heading: kycReviewText.actionColumn,
                                format: 'action',
                                render: (row) => (
                                    <RecordLink href={route('admin.kyc.show', row.id)}>
                                        {kycReviewText.reviewLink}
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
