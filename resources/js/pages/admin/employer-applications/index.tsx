import { Link } from '@inertiajs/react';
import { StatusMessage } from '@/components/form/status-message';
import { Pager } from '@/components/pager';
import { employerApplicationsText } from '@/content/admin-employer-applications';
import AdminLayout from '@/layouts/admin-layout';
import type { ApplicationStatus } from '@/types/employer-application';
import type { Paginated } from '@/types/pagination';

type ListedStatus = Exclude<ApplicationStatus, 'draft'>;

type Row = {
    id: number;
    legalName: string | null;
    pacraNumber: string | null;
    employees: number | null;
    submittedOn: string | null;
    decidedOn: string | null;
};

const cell = 'border-b border-border px-4 py-3 text-left align-top';
const statuses: ListedStatus[] = ['submitted', 'changes_requested', 'approved', 'rejected'];

// Employer applications for staff (DYN-CR-002, PHASES.md P1-D4). Drafts are not listed.
export default function EmployerApplications({
    filter,
    applications,
}: {
    filter: ListedStatus;
    applications: Paginated<Row>;
}) {
    const text = employerApplicationsText;

    return (
        <AdminLayout title={text.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{text.heading}</h1>
                <p className="text-body text-ink">{text.intro}</p>
                <StatusMessage />
                <nav className="flex flex-wrap gap-3">
                    {statuses.map((value) => (
                        <Link
                            key={value}
                            href={route('admin.employer-applications.index', { status: value })}
                            aria-current={filter === value ? 'page' : undefined}
                            className={`inline-flex min-h-11 items-center rounded-md border px-4 text-body focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald ${
                                filter === value
                                    ? 'border-emerald bg-emerald-tint text-ink'
                                    : 'border-border bg-white text-ink'
                            }`}
                        >
                            {text.status[value]}
                        </Link>
                    ))}
                </nav>
                {applications.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">{text.empty}</p>
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-border bg-white">
                        <table className="w-full text-body text-ink">
                            <thead>
                                <tr>
                                    {[
                                        text.companyColumn,
                                        text.pacraColumn,
                                        text.employeesColumn,
                                        text.submittedColumn,
                                        ...(filter === 'submitted' ? [] : [text.decidedColumn]),
                                        text.actionColumn,
                                    ].map((heading) => (
                                        <th key={heading} scope="col" className={`${cell} font-semibold`}>
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {applications.data.map((row) => (
                                    <tr key={row.id}>
                                        <td className={`${cell} wrap-anywhere`}>{row.legalName}</td>
                                        <td className={`${cell} tabular-nums`}>{row.pacraNumber}</td>
                                        <td className={`${cell} tabular-nums`}>{row.employees}</td>
                                        <td className={`${cell} tabular-nums`}>{row.submittedOn}</td>
                                        {filter !== 'submitted' && (
                                            <td className={`${cell} tabular-nums`}>{row.decidedOn}</td>
                                        )}
                                        <td className={cell}>
                                            <Link
                                                href={route('admin.employer-applications.show', row.id)}
                                                className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark"
                                            >
                                                {text.openLink}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pager
                    previous={applications.prev_page_url}
                    next={applications.next_page_url}
                    previousLabel={text.previous}
                    nextLabel={text.next}
                />
            </div>
        </AdminLayout>
    );
}
