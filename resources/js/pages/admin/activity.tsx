import { Pager } from '@/components/pager';
import { activityText, kycReviewText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { Paginated } from '@/types/pagination';

type Values = Record<string, unknown> | null;

type ActivityRow = {
    id: number;
    when: string | null;
    who: string | null;
    event: string;
    subject: string | null;
    old: Values;
    new: Values;
    ipAddress: string | null;
};

const cell = 'border-b border-border px-4 py-3 text-left align-top';

function formatValue(value: unknown): string {
    if (value === null || value === undefined) {
        return activityText.noValue;
    }

    if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') {
        return String(value);
    }

    return JSON.stringify(value);
}

function formatValues(values: Values): string {
    if (values === null) {
        return '';
    }

    return Object.entries(values)
        .map(([field, value]) => `${field} ${formatValue(value)}`)
        .join(', ');
}

// The activity log for admins (PHASES.md P1-09).
export default function Activity({ activities }: { activities: Paginated<ActivityRow> }) {
    return (
        <AdminLayout title={activityText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{activityText.heading}</h1>
                <p className="text-body text-ink">{activityText.intro}</p>
                {activities.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {activityText.empty}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-border bg-white">
                        <table className="w-full text-body text-ink">
                            <thead>
                                <tr>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {activityText.whenColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {activityText.whoColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {activityText.recordColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {activityText.whatColumn}
                                    </th>
                                    <th scope="col" className={`${cell} font-semibold`}>
                                        {activityText.ipColumn}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {activities.data.map((row) => (
                                    <tr key={row.id}>
                                        <td className={`${cell} whitespace-nowrap tabular-nums`}>{row.when}</td>
                                        <td className={cell}>{row.who ?? activityText.system}</td>
                                        <td className={cell}>{row.subject}</td>
                                        <td className={`${cell} space-y-1`}>
                                            <p>{row.event}</p>
                                            {row.old !== null && (
                                                <p className="text-caption text-ink-muted">{`${activityText.before} ${formatValues(row.old)}`}</p>
                                            )}
                                            {row.new !== null && (
                                                <p className="text-caption text-ink-muted">{`${activityText.after} ${formatValues(row.new)}`}</p>
                                            )}
                                        </td>
                                        <td className={`${cell} tabular-nums`}>{row.ipAddress}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager
                    previous={activities.prev_page_url}
                    next={activities.next_page_url}
                    previousLabel={kycReviewText.previous}
                    nextLabel={kycReviewText.next}
                />
            </div>
        </AdminLayout>
    );
}
