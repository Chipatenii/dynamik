import { Link, useForm, usePage } from '@inertiajs/react';
import { type SubmitEvent, useId, useState } from 'react';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { Pager } from '@/components/pager';
import { StatusBadge } from '@/components/status-badge';
import { employeesText } from '@/content/employer';
import EmployerLayout from '@/layouts/employer-layout';
import { type AccountStatus, accountStatusTone } from '@/types/kyc';
import type { Paginated } from '@/types/pagination';

type Employee = {
    id: number;
    name: string;
    employeeNumber: string | null;
    registeredOn: string | null;
    status: AccountStatus;
    reason: string | null;
};

type Props = {
    show: 'waiting' | 'all';
    employees: Paginated<Employee>;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function Decision({ employee }: { employee: Employee }) {
    const id = useId();
    const [rejecting, setRejecting] = useState(false);
    const confirm = useForm({});
    const reject = useForm({ reason: '' });

    function submitReject(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        reject.post(route('employer.employees.reject', employee.id), { preserveScroll: true });
    }

    if (rejecting) {
        return (
            <form onSubmit={submitReject} noValidate className="space-y-3">
                <label htmlFor={`${id}-reason`} className="block text-body text-ink">
                    {employeesText.reasonLabel}
                </label>
                <textarea
                    id={`${id}-reason`}
                    name="reason"
                    rows={3}
                    maxLength={500}
                    value={reject.data.reason}
                    onChange={(event) => {
                        reject.setData('reason', event.target.value);
                    }}
                    aria-invalid={reject.errors.reason !== undefined}
                    aria-describedby={`${id}-helper`}
                    className={`block w-full rounded-sm border bg-white p-3 text-body text-ink ${focusRing} ${reject.errors.reason === undefined ? 'border-border' : 'border-danger'}`}
                />
                <p id={`${id}-helper`} className="text-caption text-ink-muted">
                    {employeesText.reasonHelper}
                </p>
                {reject.errors.reason !== undefined && (
                    <p className="text-caption text-danger">{reject.errors.reason}</p>
                )}
                <div className="flex flex-wrap gap-3">
                    <SubmitButton processing={reject.processing} variant="danger">
                        {employeesText.saveReason}
                    </SubmitButton>
                    <button
                        type="button"
                        onClick={() => {
                            setRejecting(false);
                        }}
                        className={`inline-flex min-h-11 items-center rounded-md border border-emerald bg-white px-4 text-body text-emerald ${focusRing}`}
                    >
                        {employeesText.cancel}
                    </button>
                </div>
            </form>
        );
    }

    return (
        <div className="flex flex-wrap gap-3">
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    confirm.post(route('employer.employees.confirm', employee.id), { preserveScroll: true });
                }}
            >
                <SubmitButton processing={confirm.processing}>{employeesText.confirm}</SubmitButton>
            </form>
            <button
                type="button"
                onClick={() => {
                    setRejecting(true);
                }}
                className={`inline-flex min-h-11 items-center rounded-md border border-danger bg-white px-4 text-body text-danger ${focusRing}`}
            >
                {employeesText.reject}
            </button>
        </div>
    );
}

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
                        <li key={employee.id} className="space-y-4 rounded-lg border border-border bg-white p-6">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="text-card-heading text-ink">{employee.name}</h2>
                                <StatusBadge tone={accountStatusTone[employee.status]}>
                                    {employeesText.status[employee.status]}
                                </StatusBadge>
                            </div>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <dt className="text-caption text-ink-muted">{employeesText.numberColumn}</dt>
                                    <dd className="text-body text-ink">{employee.employeeNumber}</dd>
                                </div>
                                <div>
                                    <dt className="text-caption text-ink-muted">{employeesText.registeredColumn}</dt>
                                    <dd className="text-body text-ink tabular-nums">{employee.registeredOn}</dd>
                                </div>
                            </dl>
                            {employee.status === 'pending_employer' && <Decision employee={employee} />}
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
