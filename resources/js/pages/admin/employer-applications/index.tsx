import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { StatusFilter } from '@/components/status-filter';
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
                <StatusFilter
                    options={statuses.map((value) => ({
                        label: text.status[value],
                        selected: filter === value,
                        href: route('admin.employer-applications.index', { status: value }),
                    }))}
                />
                {applications.data.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">{text.empty}</p>
                ) : (
                    <ResponsiveTable
                        rows={applications.data}
                        rowKey={(row) => row.id}
                        columns={[
                            { heading: text.companyColumn, format: 'title', render: (row) => row.legalName },
                            { heading: text.pacraColumn, render: (row) => row.pacraNumber },
                            { heading: text.employeesColumn, format: 'number', render: (row) => row.employees },
                            { heading: text.submittedColumn, format: 'date', render: (row) => row.submittedOn },
                            filter !== 'submitted' && {
                                heading: text.decidedColumn,
                                format: 'date',
                                render: (row) => row.decidedOn,
                            },
                            {
                                heading: text.actionColumn,
                                format: 'action',
                                render: (row) => (
                                    <RecordLink href={route('admin.employer-applications.show', row.id)}>
                                        {text.openLink}
                                    </RecordLink>
                                ),
                            },
                        ]}
                    />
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
