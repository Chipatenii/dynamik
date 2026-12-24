import { useForm } from '@inertiajs/react';
import { type SubmitEvent, useId, useState } from 'react';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { StatusBadge } from '@/components/status-badge';
import { employeeConfirmText, employeesText } from '@/content/employer';
import { type AccountStatus, accountStatusTone } from '@/types/kyc';

export type Employee = {
    id: number;
    name: string;
    employeeNumber: string | null;
    registeredOn: string | null;
    status: AccountStatus;
    reason: string | null;
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function Decision({ employee }: { employee: Employee }) {
    const id = useId();
    const [rejecting, setRejecting] = useState(false);
    const confirm = useForm({});
    const reject = useForm({ reason: '' });
    const { ask, dialog } = useConfirm();

    // Rejecting is final. Without a reason the server's message asks for one (PHASES.md P1-R2).
    function submitReject(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        const save = () => {
            reject.post(route('employer.employees.reject', employee.id), { preserveScroll: true });
        };

        if (reject.data.reason.trim() === '') save();
        else
            ask(
                {
                    action: employeeConfirmText.reject,
                    name: employee.name,
                    final: true,
                    button: employeesText.reject,
                    variant: 'danger',
                },
                save,
            );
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
                    aria-describedby={`${id}-helper${reject.errors.reason === undefined ? '' : ` ${id}-error`}`}
                    className={`block w-full rounded-sm border bg-white p-3 text-body text-ink ${focusRing} ${reject.errors.reason === undefined ? 'border-border' : 'border-danger'}`}
                />
                <p id={`${id}-helper`} className="text-caption text-ink-muted">
                    {employeesText.reasonHelper}
                </p>
                {reject.errors.reason !== undefined && (
                    <p id={`${id}-error`} className="text-caption text-danger">
                        {reject.errors.reason}
                    </p>
                )}
                <FormActions>
                    <SubmitButton processing={reject.processing} variant="danger">
                        {employeesText.saveReason}
                    </SubmitButton>
                    <button
                        type="button"
                        onClick={() => {
                            setRejecting(false);
                        }}
                        className={`inline-flex min-h-11 w-full items-center justify-center rounded-md border border-emerald bg-white px-4 py-2 text-center text-body text-emerald sm:w-auto ${focusRing}`}
                    >
                        {employeesText.cancel}
                    </button>
                </FormActions>
                {dialog}
            </form>
        );
    }

    return (
        <FormActions>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    ask(
                        { action: employeeConfirmText.confirm, name: employee.name, button: employeesText.confirm },
                        () => {
                            confirm.post(route('employer.employees.confirm', employee.id), { preserveScroll: true });
                        },
                    );
                }}
            >
                <SubmitButton processing={confirm.processing}>{employeesText.confirm}</SubmitButton>
                {dialog}
            </form>
            <button
                type="button"
                onClick={() => {
                    setRejecting(true);
                }}
                className={`inline-flex min-h-11 w-full items-center justify-center rounded-md border border-danger bg-white px-4 py-2 text-center text-body text-danger sm:w-auto ${focusRing}`}
            >
                {employeesText.reject}
            </button>
        </FormActions>
    );
}

// One employee and, while they wait, the buttons to confirm or reject them (PHASES.md P1-X2
// and P1-C1). Used on the home page and the employees page, so both behave the same.
export function EmployeeCard({ employee, headingLevel = 'h2' }: { employee: Employee; headingLevel?: 'h2' | 'h3' }) {
    const Heading = headingLevel;

    return (
        <div className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Heading className="text-card-heading text-ink">{employee.name}</Heading>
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
            {employee.status === 'active' && (
                <ReasonForm
                    label={employeesText.markLeft}
                    fieldLabel={employeesText.leftReasonLabel}
                    cancelLabel={employeesText.cancel}
                    action={route('employer.employees.left', employee.id)}
                    confirmation={{ action: employeeConfirmText.markLeft, name: employee.name }}
                />
            )}
        </div>
    );
}
