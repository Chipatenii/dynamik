import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { CheckboxField } from '@/components/form/checkbox-field';
import { SelectField } from '@/components/form/select-field';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { employersText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

type Method = keyof typeof employersText.methods;
type Status = keyof typeof employersText.statuses;

type Employer = {
    id: number;
    name: string;
    mouReference: string;
    mouStartDate: string;
    mouEndDate: string | null;
    paydayDay: number;
    repaymentMethod: Method;
    maxTenureMonths: number;
    payrollCutoffDays: number;
    status: Status;
    maxPortalUsers: number;
    preApprovalFormRequired: boolean;
};

type Props = {
    employer: Employer | null;
    repaymentMethods: Method[];
    statuses: Status[];
};

// Adding or changing an employer and its payroll settings (PHASES.md P1-X1, P1-C4 and P1-D5).
export default function EmployerForm({ employer, repaymentMethods, statuses }: Props) {
    const form = useForm({
        name: employer?.name ?? '',
        mou_reference: employer?.mouReference ?? '',
        mou_start_date: employer?.mouStartDate ?? '',
        mou_end_date: employer?.mouEndDate ?? '',
        payday_day: String(employer?.paydayDay ?? ''),
        repayment_method: employer?.repaymentMethod ?? 'payroll_deduction',
        max_tenure_months: String(employer?.maxTenureMonths ?? 1),
        payroll_cutoff_days: String(employer?.payrollCutoffDays ?? 7),
        status: employer?.status ?? 'active',
        max_portal_users: String(employer?.maxPortalUsers ?? 2),
        pre_approval_form_required: employer?.preApprovalFormRequired ?? false,
    });
    const heading = employer === null ? employersText.createHeading : employersText.editHeading;
    const payroll = form.data.repayment_method === 'payroll_deduction';

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();

        if (employer === null) {
            form.post(route('admin.employers.store'));
        } else {
            form.put(route('admin.employers.update', employer.id));
        }
    }

    const text = (
        name: Exclude<keyof typeof form.data, 'pre_approval_form_required'>,
        label: string,
        options: { type?: 'text' | 'date'; helper?: string; numeric?: boolean } = {},
    ) => (
        <TextField
            id={name}
            name={name}
            type={options.type ?? 'text'}
            label={label}
            value={form.data[name]}
            onChange={(value) => {
                form.setData(name, value);
            }}
            error={form.errors[name]}
            helper={options.helper}
            inputMode={options.numeric === true ? 'numeric' : undefined}
            autoComplete="off"
        />
    );

    return (
        <AdminLayout title={heading}>
            <div className="max-w-2xl space-y-6">
                <Link
                    href={route('admin.employers.index')}
                    className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    {employersText.backToList}
                </Link>
                <h1 className="text-page-title text-ink">{heading}</h1>
                <form
                    onSubmit={submit}
                    noValidate
                    className="space-y-6 rounded-lg border border-border bg-white p-4 md:p-6"
                >
                    {text('name', employersText.nameLabel)}
                    {text('mou_reference', employersText.mouReferenceLabel)}
                    <div className="grid gap-6 md:grid-cols-2">
                        {text('mou_start_date', employersText.mouStartLabel, { type: 'date' })}
                        {text('mou_end_date', employersText.mouEndLabel, {
                            type: 'date',
                            helper: employersText.mouEndHelper,
                        })}
                    </div>
                    <SelectField
                        id="repayment_method"
                        name="repayment_method"
                        label={employersText.methodLabel}
                        value={form.data.repayment_method}
                        options={repaymentMethods.map((method) => ({
                            value: method,
                            label: employersText.methods[method],
                        }))}
                        onChange={(value) => {
                            form.setData('repayment_method', value as Method);
                        }}
                        error={form.errors.repayment_method}
                    />
                    {text('payday_day', employersText.paydayLabel, {
                        helper: employersText.paydayHelper,
                        numeric: true,
                    })}
                    {payroll && (
                        <div className="grid gap-6 md:grid-cols-2">
                            {text('max_tenure_months', employersText.maxTenureLabel, {
                                helper: employersText.maxTenureHelper,
                                numeric: true,
                            })}
                            {text('payroll_cutoff_days', employersText.cutoffLabel, {
                                helper: employersText.cutoffHelper,
                                numeric: true,
                            })}
                        </div>
                    )}
                    <CheckboxField
                        id="pre_approval_form_required"
                        name="pre_approval_form_required"
                        label={employersText.preApprovalLabel}
                        checked={form.data.pre_approval_form_required}
                        onChange={(checked) => {
                            form.setData('pre_approval_form_required', checked);
                        }}
                        helper={employersText.preApprovalHelper}
                        error={form.errors.pre_approval_form_required}
                    />
                    {text('max_portal_users', employersText.maxPortalUsersLabel, {
                        helper: employersText.maxPortalUsersHelper,
                        numeric: true,
                    })}
                    <SelectField
                        id="status"
                        name="status"
                        label={employersText.statusLabel}
                        value={form.data.status}
                        options={statuses.map((status) => ({ value: status, label: employersText.statuses[status] }))}
                        onChange={(value) => {
                            form.setData('status', value as Status);
                        }}
                        error={form.errors.status}
                    />
                    <SubmitButton processing={form.processing}>
                        {employer === null ? employersText.createButton : employersText.saveButton}
                    </SubmitButton>
                </form>
            </div>
        </AdminLayout>
    );
}
