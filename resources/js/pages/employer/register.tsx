import { Link, useForm } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { AuthCard } from '@/components/auth-card';
import { SelectField } from '@/components/form/select-field';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { applicantRegisterText } from '@/content/employer-application';
import PublicLayout from '@/layouts/public-layout';
import type { ApplicantRole } from '@/types/employer-application';

const roles: ApplicantRole[] = ['hr', 'payroll'];

// Employer self-registration, first step (DYN-CR-002, PHASES.md P1-D1).
export default function EmployerRegister() {
    const form = useForm({ name: '', email: '', phone: '', role: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('employer.register.store'));
    }

    return (
        <PublicLayout title={applicantRegisterText.heading}>
            <AuthCard heading={applicantRegisterText.heading}>
                <p className="text-body text-ink">{applicantRegisterText.intro}</p>
                <StatusMessage />
                <form onSubmit={submit} noValidate className="space-y-6">
                    <TextField
                        id="name"
                        name="name"
                        label={applicantRegisterText.nameLabel}
                        value={form.data.name}
                        onChange={(value) => {
                            form.setData('name', value);
                        }}
                        error={form.errors.name}
                        autoComplete="name"
                        maxLength={255}
                    />
                    <TextField
                        id="email"
                        name="email"
                        type="email"
                        label={applicantRegisterText.emailLabel}
                        value={form.data.email}
                        onChange={(value) => {
                            form.setData('email', value);
                        }}
                        error={form.errors.email}
                        helper={applicantRegisterText.emailHelper}
                        autoComplete="email"
                        maxLength={255}
                    />
                    <TextField
                        id="phone"
                        name="phone"
                        type="tel"
                        label={applicantRegisterText.phoneLabel}
                        value={form.data.phone}
                        onChange={(value) => {
                            form.setData('phone', value);
                        }}
                        error={form.errors.phone}
                        helper={applicantRegisterText.phoneHelper}
                        autoComplete="tel"
                        inputMode="tel"
                        maxLength={20}
                    />
                    <SelectField
                        id="role"
                        name="role"
                        label={applicantRegisterText.roleLabel}
                        value={form.data.role}
                        options={roles.map((role) => ({ value: role, label: applicantRegisterText.roles[role] }))}
                        placeholder={applicantRegisterText.roleChoose}
                        onChange={(value) => {
                            form.setData('role', value);
                        }}
                        error={form.errors.role}
                    />
                    <SubmitButton processing={form.processing}>{applicantRegisterText.button}</SubmitButton>
                </form>
                <p className="border-t border-border pt-6 text-body text-ink">
                    {applicantRegisterText.haveAccount}{' '}
                    <Link
                        href={route('employer.login')}
                        className="inline-flex min-h-11 items-center text-emerald underline underline-offset-4 hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        {applicantRegisterText.loginLink}
                    </Link>
                </p>
            </AuthCard>
        </PublicLayout>
    );
}
