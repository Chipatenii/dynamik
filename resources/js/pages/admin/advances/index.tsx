import { Link } from '@inertiajs/react';
import { StatusMessage } from '@/components/form/status-message';
import { Pager } from '@/components/pager';
import { StatusBadge } from '@/components/status-badge';
import { advancesText, kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import { type AdvanceStatus, type AdvanceSummary, advanceStatusTone } from '@/types/advance';
import type { Paginated } from '@/types/pagination';

type Row = AdvanceSummary & { name: string; employer: string };

const cell = 'border-b border-border px-4 py-3 text-left align-top';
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
                    <div className="overflow-x-auto rounded-lg border border-border bg-white">
                        <table className="w-full text-body text-ink">
                            <thead>
                                <tr>
                                    {[
                                        advancesText.nameColumn,
                                        advancesText.amountColumn,
                                        advancesText.termColumn,
                                        advancesText.statusColumn,
                                        advancesText.appliedColumn,
                                        advancesText.actionColumn,
                                    ].map((heading) => (
                                        <th key={heading} scope="col" className={`${cell} font-semibold`}>
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {advances.data.map((row) => (
                                    <tr key={row.id}>
                                        <td className={cell}>
                                            <p>{row.name}</p>
                                            <p className="text-caption text-ink-muted">{row.employer}</p>
                                        </td>
                                        <td className={`${cell} tabular-nums`}>{row.amount}</td>
                                        <td className={`${cell} tabular-nums`}>
                                            {row.months !== null
                                                ? `${String(row.months)} ${row.months === 1 ? advancesText.month : advancesText.months}`
                                                : `${advancesText.repayOn} ${row.repaymentDate ?? ''}`}
                                        </td>
                                        <td className={cell}>
                                            <StatusBadge tone={advanceStatusTone[row.status]}>
                                                {advancesText.status[row.status]}
                                            </StatusBadge>
                                        </td>
                                        <td className={`${cell} tabular-nums`}>{row.appliedOn}</td>
                                        <td className={cell}>
                                            <Link
                                                href={route('admin.advances.show', row.id)}
                                                className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark"
                                            >
                                                {advancesText.openLink}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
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
