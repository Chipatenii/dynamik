import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { CheckboxField } from '@/components/form/checkbox-field';
import { FileField } from '@/components/form/file-field';
import { SelectField } from '@/components/form/select-field';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { employersText } from '@/content/admin';
import { employerSetUpText as text } from '@/content/admin-employer-applications';
import { documentsText } from '@/content/kyc';
import AdminLayout from '@/layouts/admin-layout';

type Method = keyof typeof employersText.methods;
type Role = keyof typeof text.roles;

type Props = {
    application: { id: number; legalName: string | null };
    applicant: { name: string; email: string | null; role: Role };
    otherRole: Role;
    defaults: {
        name: string;
        paydayDay: string;
        repaymentMethod: Method;
        contactName: string;
        contactEmail: string;
        contactPhone: string;
    };
    repaymentMethods: Method[];
    maxFileMegabytes: number;
};

type Fields = {
    name: string;
    mou_reference: string;
    mou_start_date: string;
    mou_end_date: string;
    payday_day: string;
    repayment_method: Method;
    max_tenure_months: string;
    payroll_cutoff_days: string;
    max_portal_users: string;
    pre_approval_form_required: boolean;
    contact_name: string;
    contact_email: string;
    contact_phone: string;
    signed_mou: File | null;
};

type TextKey = Exclude<keyof Fields, 'repayment_method' | 'signed_mou' | 'pre_approval_form_required'>;

const panel = 'space-y-6 rounded-lg border border-border bg-white p-4 md:p-6';

// Setting up the employer of an approved application (PHASES.md P1-D5): the MOU and payroll
// settings, the signed MOU and the second contact. The server checks everything again.
export default function EmployerSetUp({
    application,
    applicant,
    otherRole,
    defaults,
    repaymentMethods,
    maxFileMegabytes,
}: Props) {
    const form = useForm<Fields>({
        name: defaults.name,
        mou_reference: '',
        mou_start_date: '',
        mou_end_date: '',
        payday_day: defaults.paydayDay,
        repayment_method: defaults.repaymentMethod,
        max_tenure_months: '1',
        payroll_cutoff_days: '7',
        max_portal_users: '2',
        pre_approval_form_required: false,
        contact_name: defaults.contactName,
        contact_email: defaults.contactEmail,
        contact_phone: defaults.contactPhone,
        signed_mou: null,
    });
    const payroll = form.data.repayment_method === 'payroll_deduction';

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('admin.employer-applications.set-up.store', application.id), { forceFormData: true });
    }

    const field = (
        name: TextKey,
        label: string,
        options: { type?: 'text' | 'date' | 'email' | 'tel'; helper?: string; numeric?: boolean } = {},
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
            inputMode={options.numeric === true ? 'numeric' : options.type === 'tel' ? 'tel' : undefined}
            autoComplete="off"
        />
    );

    return (
        <AdminLayout title={text.heading}>
            <div className="max-w-2xl space-y-6">
                <Link
                    href={route('admin.employer-applications.show', application.id)}
                    className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    {text.backToApplication}
                </Link>
                <h1 className="text-page-title text-ink">{text.heading}</h1>
                {application.legalName !== null && (
                    <p className="text-body wrap-anywhere text-ink">{application.legalName}</p>
                )}
                <p className="text-body text-ink">{text.intro}</p>

                <form onSubmit={submit} noValidate className="space-y-6">
                    <section aria-labelledby="mou-heading" className={panel}>
                        <h2 id="mou-heading" className="text-card-heading text-ink">
                            {text.mouHeading}
                        </h2>
                        {field('name', employersText.nameLabel)}
                        {field('mou_reference', employersText.mouReferenceLabel)}
                        <div className="grid gap-6 md:grid-cols-2">
                            {field('mou_start_date', employersText.mouStartLabel, { type: 'date' })}
                            {field('mou_end_date', employersText.mouEndLabel, {
                                type: 'date',
                                helper: employersText.mouEndHelper,
                            })}
                        </div>
                        <FileField
                            id="signed_mou"
                            name="signed_mou"
                            label={employersText.signedMouLabel}
                            onChange={(file) => {
                                form.setData('signed_mou', file);
                            }}
                            error={form.errors.signed_mou}
                            helper={`${documentsText.fileHelperStart} ${String(maxFileMegabytes)} ${documentsText.fileHelperEnd}`}
                        />
                    </section>

                    <section aria-labelledby="settings-heading" className={panel}>
                        <h2 id="settings-heading" className="text-card-heading text-ink">
                            {text.settingsHeading}
                        </h2>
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
                        {field('payday_day', employersText.paydayLabel, {
                            helper: employersText.paydayHelper,
                            numeric: true,
                        })}
                        {payroll && (
                            <div className="grid gap-6 md:grid-cols-2">
                                {field('max_tenure_months', employersText.maxTenureLabel, {
                                    helper: employersText.maxTenureHelper,
                                    numeric: true,
                                })}
                                {field('payroll_cutoff_days', employersText.cutoffLabel, {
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
                    </section>

                    <section aria-labelledby="users-heading" className={panel}>
                        <h2 id="users-heading" className="text-card-heading text-ink">
                            {text.usersHeading}
                        </h2>
                        <p className="text-body text-ink">{text.usersIntro}</p>
                        <dl className="grid gap-4 md:grid-cols-2">
                            <div>
                                <dt className="text-caption text-ink-muted">{text.applicantLabel}</dt>
                                <dd className="text-body wrap-anywhere text-ink">{applicant.name}</dd>
                                <dd className="text-caption text-ink-muted">{text.roles[applicant.role]}</dd>
                                <dd className="text-caption break-all text-ink-muted">{applicant.email}</dd>
                            </div>
                        </dl>
                        <h3 className="text-card-heading text-ink">{text.roles[otherRole]}</h3>
                        {field('contact_name', employersText.userNameLabel)}
                        {field('contact_email', employersText.userEmailLabel, { type: 'email' })}
                        {field('contact_phone', employersText.userPhoneLabel, {
                            type: 'tel',
                            helper: employersText.userPhoneHelper,
                        })}
                        {field('max_portal_users', employersText.maxPortalUsersLabel, {
                            helper: employersText.maxPortalUsersHelper,
                            numeric: true,
                        })}
                    </section>

                    <SubmitButton processing={form.processing}>{text.submitButton}</SubmitButton>
                </form>
            </div>
        </AdminLayout>
    );
}
