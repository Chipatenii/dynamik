import { Link } from '@inertiajs/react';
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

const cell = 'border-b border-border px-4 py-3 text-left align-top';

// Staff accounts and roles, for admins (PHASES.md P1-09).
export default function StaffIndex({ members }: { members: StaffRow[] }) {
    return (
        <AdminLayout title={staffAdminText.heading}>
            <div className="space-y-6">
                <h1 className="text-page-title text-ink">{staffAdminText.heading}</h1>
                <StatusMessage />
                <ButtonLink href={route('admin.staff.create')}>{staffAdminText.addButton}</ButtonLink>
                <div className="overflow-x-auto rounded-lg border border-border bg-white">
                    <table className="w-full text-body text-ink">
                        <thead>
                            <tr>
                                <th scope="col" className={`${cell} font-semibold`}>
                                    {staffAdminText.nameColumn}
                                </th>
                                <th scope="col" className={`${cell} font-semibold`}>
                                    {staffAdminText.emailColumn}
                                </th>
                                <th scope="col" className={`${cell} font-semibold`}>
                                    {staffAdminText.roleColumn}
                                </th>
                                <th scope="col" className={`${cell} font-semibold`}>
                                    {staffAdminText.statusColumn}
                                </th>
                                <th scope="col" className={`${cell} font-semibold`}>
                                    {staffAdminText.actionColumn}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {members.map((member) => (
                                <tr key={member.id}>
                                    <td className={cell}>{member.name}</td>
                                    <td className={`${cell} break-all`}>{member.email}</td>
                                    <td className={cell}>
                                        <p>{member.role === null ? '' : staffRoleLabel(member.role)}</p>
                                        {member.approvesEmployers && (
                                            <p className="text-caption text-ink-muted">
                                                {staffAdminText.approvesEmployers}
                                            </p>
                                        )}
                                    </td>
                                    <td className={cell}>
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
                                    </td>
                                    <td className={cell}>
                                        <Link
                                            href={route('admin.staff.edit', member.id)}
                                            className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark"
                                        >
                                            {staffAdminText.editLink}
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
