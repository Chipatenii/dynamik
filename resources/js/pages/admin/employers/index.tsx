import { Link } from '@inertiajs/react';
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

const cell = 'border-b border-border px-4 py-3 text-left align-top';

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
                    <div className="overflow-x-auto rounded-lg border border-border bg-white">
                        <table className="w-full text-body text-ink">
                            <thead>
                                <tr>
                                    {[
                                        employersText.nameColumn,
                                        employersText.mouColumn,
                                        employersText.methodColumn,
                                        employersText.paydayColumn,
                                        employersText.employeesColumn,
                                        employersText.statusColumn,
                                        employersText.actionColumn,
                                    ].map((heading) => (
                                        <th key={heading} scope="col" className={`${cell} font-semibold`}>
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {employers.map((employer) => (
                                    <tr key={employer.id}>
                                        <td className={cell}>{employer.name}</td>
                                        <td className={cell}>{employer.mouReference}</td>
                                        <td className={cell}>{employersText.methods[employer.repaymentMethod]}</td>
                                        <td className={`${cell} text-right tabular-nums`}>{employer.paydayDay}</td>
                                        <td className={`${cell} text-right tabular-nums`}>{employer.employees}</td>
                                        <td className={cell}>
                                            <StatusBadge tone={employer.status === 'active' ? 'success' : 'neutral'}>
                                                {employersText.statuses[employer.status]}
                                            </StatusBadge>
                                        </td>
                                        <td className={cell}>
                                            <Link
                                                href={route('admin.employers.show', employer.id)}
                                                className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark"
                                            >
                                                {employersText.openLink}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
