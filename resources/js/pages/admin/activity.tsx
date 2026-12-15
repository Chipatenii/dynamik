import { ResponsiveTable } from '@/components/responsive-table';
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
                    <ResponsiveTable
                        rows={activities.data}
                        rowKey={(row) => row.id}
                        columns={[
                            { heading: activityText.whenColumn, format: 'date', render: (row) => row.when },
                            { heading: activityText.whoColumn, render: (row) => row.who ?? activityText.system },
                            { heading: activityText.recordColumn, render: (row) => row.subject },
                            {
                                heading: activityText.whatColumn,
                                render: (row) => (
                                    <div className="space-y-1 text-left">
                                        <p>{row.event}</p>
                                        {row.old !== null && (
                                            <p className="text-caption text-ink-muted">
                                                {activityText.before} {formatValues(row.old)}
                                            </p>
                                        )}
                                        {row.new !== null && (
                                            <p className="text-caption text-ink-muted">
                                                {activityText.after} {formatValues(row.new)}
                                            </p>
                                        )}
                                    </div>
                                ),
                            },
                            { heading: activityText.ipColumn, render: (row) => row.ipAddress },
                        ]}
                    />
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
