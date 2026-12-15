import { RecordLink, ResponsiveTable } from '@/components/responsive-table';
import { PageHeading } from '@/components/page-heading';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { StatusBadge } from '@/components/status-badge';
import { staffAdminText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import { type StaffRole, staffRoleLabel } from '@/types/staff';

type StaffRow = {
    id: number;
    name: string;
    email: string | null;
    role: StaffRole | null;
    approvesEmployers: boolean;
    active: boolean;
    twoFactor: boolean;
    passwordSet: boolean;
};

// Staff accounts and roles, for admins (PHASES.md P1-09).
export default function StaffIndex({ members }: { members: StaffRow[] }) {
    return (
        <AdminLayout title={staffAdminText.heading}>
            <div className="space-y-6">
                <PageHeading
                    title={staffAdminText.heading}
                    action={<ButtonLink href={route('admin.staff.create')}>{staffAdminText.addButton}</ButtonLink>}
                />
                <StatusMessage />
                <ResponsiveTable
                    rows={members}
                    rowKey={(row) => row.id}
                    columns={[
                        { heading: staffAdminText.nameColumn, format: 'title', render: (member) => member.name },
                        { heading: staffAdminText.emailColumn, render: (member) => member.email },
                        {
                            heading: staffAdminText.roleColumn,
                            render: (member) => (
                                <>
                                    <p>{member.role === null ? '' : staffRoleLabel(member.role)}</p>
                                    {member.approvesEmployers && (
                                        <p className="text-caption text-ink-muted">
                                            {staffAdminText.approvesEmployers}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                        {
                            heading: staffAdminText.statusColumn,
                            render: (member) => (
                                <div className="flex flex-wrap gap-2">
                                    <StatusBadge tone={member.active ? 'success' : 'danger'}>
                                        {member.active ? staffAdminText.active : staffAdminText.disabled}
                                    </StatusBadge>
                                    {!member.passwordSet && (
                                        <StatusBadge tone="neutral">{staffAdminText.invited}</StatusBadge>
                                    )}
                                    {member.passwordSet && !member.twoFactor && (
                                        <StatusBadge tone="info">{staffAdminText.noTwoFactor}</StatusBadge>
                                    )}
                                </div>
                            ),
                        },
                        {
                            heading: staffAdminText.actionColumn,
                            format: 'action',
                            render: (row) => (
                                <RecordLink href={route('admin.staff.edit', row.id)}>
                                    {staffAdminText.editLink}
                                </RecordLink>
                            ),
                        },
                    ]}
                />
            </div>
        </AdminLayout>
    );
}
