import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { StatusBadge } from '@/components/status-badge';
import { employersText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

type Row = {
    id: number;
    name: string;
    mouReference: string;
    repaymentMethod: keyof typeof employersText.methods;
    paydayDay: number;
    status: keyof typeof employersText.statuses;
    employees: number;
};

// MOU partners (PHASES.md P1-X1).
export default function EmployersIndex({ employers }: { employers: Row[] }) {
    return (
        <AdminLayout title={employersText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{employersText.heading}</h1>
                <StatusMessage />
                <ButtonLink href={route('admin.employers.create')}>{employersText.addButton}</ButtonLink>
                {employers.length === 0 ? (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {employersText.empty}
                    </p>
                ) : (
                    <ResponsiveTable
                        rows={employers}
                        rowKey={(row) => row.id}
                        columns={[
                            { heading: employersText.nameColumn, format: 'title', render: (row) => row.name },
                            { heading: employersText.mouColumn, render: (row) => row.mouReference },
                            {
                                heading: employersText.methodColumn,
                                render: (row) => employersText.methods[row.repaymentMethod],
                            },
                            { heading: employersText.paydayColumn, format: 'number', render: (row) => row.paydayDay },
                            {
                                heading: employersText.employeesColumn,
                                format: 'number',
                                render: (row) => row.employees,
                            },
                            {
                                heading: employersText.statusColumn,
                                render: (row) => (
                                    <StatusBadge tone={row.status === 'active' ? 'success' : 'neutral'}>
                                        {employersText.statuses[row.status]}
                                    </StatusBadge>
                                ),
                            },
                            {
                                heading: employersText.actionColumn,
                                format: 'action',
                                render: (row) => (
                                    <RecordLink href={route('admin.employers.show', row.id)}>
                                        {employersText.openLink}
                                    </RecordLink>
                                ),
                            },
                        ]}
                    />
                )}
            </div>
        </AdminLayout>
    );
}
