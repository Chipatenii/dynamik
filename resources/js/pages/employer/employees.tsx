import { Link, usePage } from '@inertiajs/react';
import { type Employee, EmployeeCard } from '@/components/employer/employee-card';
import { StatusMessage } from '@/components/form/status-message';
import { Pager } from '@/components/pager';
import { employeesText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';
import type { Paginated } from '@/types/pagination';

type Props = {
    show: 'waiting' | 'all';
    employees: Paginated<Employee>;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

// Confirming new employees (PHASES.md P1-X2 and P1-C1). Cards rather than a table, so the
// decision buttons fit on a phone.
export default function Employees({ show, employees }: Props) {
    const { errors } = usePage().props;
    const tab = (value: 'waiting' | 'all', label: string) => (
        <Link
            href={route('employer.employees.index', value === 'all' ? { show: 'all' } : {})}
            aria-current={show === value ? 'page' : undefined}
            className={`inline-flex min-h-11 items-center rounded-md border px-4 text-body ${focusRing} ${
                show === value ? 'border-emerald bg-emerald-tint text-ink' : 'border-border bg-white text-ink'
            }`}
        >
            {label}
        </Link>
    );

    return (
        <EmployerLayout title={employeesText.heading}>
            <div className="max-w-4xl space-y-6">
                <h1 className="text-page-title text-ink">{employeesText.heading}</h1>
                <p className="text-body text-ink">{employeesText.intro}</p>
                <StatusMessage />
                {errors.employee !== undefined && (
                    <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                        {errors.employee}
                    </p>
                )}
                <nav className="flex flex-wrap gap-3">
                    {tab('waiting', employeesText.showWaiting)}
                    {tab('all', employeesText.showAll)}
                </nav>
                {employees.data.length === 0 && (
                    <p className="rounded-lg border border-border bg-white p-6 text-body text-ink">
                        {show === 'waiting' ? employeesText.empty : employeesText.emptyAll}
                    </p>
                )}
                <ul className="space-y-4">
                    {employees.data.map((employee) => (
                        <li key={employee.id}>
                            <EmployeeCard employee={employee} />
                        </li>
                    ))}
                </ul>
                <Pager
                    previous={employees.prev_page_url}
                    next={employees.next_page_url}
                    previousLabel={employeesText.previous}
                    nextLabel={employeesText.next}
                />
            </div>
        </EmployerLayout>
    );
}
