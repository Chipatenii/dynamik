import { Link } from '@inertiajs/react';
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

const cell = 'border-b border-border px-4 py-3 text-left align-top';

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
                    <div className="overflow-x-auto rounded-lg border border-border bg-white">
                        <table className="w-full text-body text-ink">
                            <thead>
                                <tr>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {kycReviewText.nameColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {kycReviewText.phoneColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {kycReviewText.waitingColumn}
                                    </th>
                                    <th scope="col" className={`${cell} text-right font-semibold`}>
                                        {kycReviewText.pendingColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {kycReviewText.actionColumn}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {borrowers.data.map((row) => (
                                    <tr key={row.id}>
                                        <td className={cell}>
                                            <p>{row.name}</p>
                                            <p className="text-caption text-ink-muted">{row.employer}</p>
                                        </td>
                                        <td className={`${cell} tabular-nums`}>{row.phone}</td>
                                        <td className={`${cell} tabular-nums`}>{row.waitingSince}</td>
                                        <td className={`${cell} text-right tabular-nums`}>{row.pendingCount}</td>
                                        <td className={cell}>
                                            <Link
                                                href={route('admin.kyc.show', row.id)}
                                                className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark"
                                            >
                                                {kycReviewText.reviewLink}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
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
