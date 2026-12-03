import { Link, useForm, usePage } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { PricingVersionForm, type PricingVersion, PricingVersionsTable } from '@/components/admin/pricing-versions';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { StatusBadge } from '@/components/status-badge';
import { employersText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';

type Employer = {
    id: number;
    name: string;
    mouReference: string;
    mouStartDate: string;
    mouEndDate: string | null;
    paydayDay: number;
    repaymentMethod: keyof typeof employersText.methods;
    maxTenureMonths: number;
    payrollCutoffDays: number;
    contractExpiryRule: keyof typeof employersText.contractRules;
    status: keyof typeof employersText.statuses;
};

type PortalUser = {
    id: number;
    name: string;
    email: string | null;
    active: boolean;
    passwordSet: boolean;
    twoFactor: boolean;
};

type Props = {
    employer: Employer;
    users: PortalUser[];
    pricing: PricingVersion[];
    today: string;
};

const panel = 'space-y-4 rounded-lg border border-border bg-white p-6';

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <dt className="text-caption text-ink-muted">{label}</dt>
            <dd className="text-body text-ink">{value}</dd>
        </div>
    );
}

function UserRow({ user }: { user: PortalUser }) {
    const toggle = useForm({ active: !user.active });
    const link = useForm({});
    const reset = useForm({});

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border p-4">
            <div>
                <p className="text-body text-ink">{user.name}</p>
                <p className="text-caption break-all text-ink-muted">{user.email}</p>
                <div className="mt-2 flex flex-wrap gap-2">
                    <StatusBadge tone={user.active ? 'success' : 'neutral'}>
                        {user.active ? employersText.userActive : employersText.userOff}
                    </StatusBadge>
                    {!user.passwordSet && <StatusBadge tone="neutral">{employersText.userInvited}</StatusBadge>}
                    {user.passwordSet && !user.twoFactor && (
                        <StatusBadge tone="info">{employersText.noTwoFactor}</StatusBadge>
                    )}
                </div>
            </div>
            <div className="flex flex-wrap gap-3">
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        link.post(route('admin.employer-users.link', user.id), { preserveScroll: true });
                    }}
                >
                    <SubmitButton processing={link.processing} variant="secondary">
                        {employersText.sendLink}
                    </SubmitButton>
                </form>
                {user.twoFactor && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            reset.post(route('admin.employer-users.reset-two-factor', user.id), {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <SubmitButton processing={reset.processing} variant="danger">
                            {employersText.resetTwoFactor}
                        </SubmitButton>
                    </form>
                )}
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        toggle.put(route('admin.employer-users.update', user.id), { preserveScroll: true });
                    }}
                >
                    <SubmitButton processing={toggle.processing} variant={user.active ? 'danger' : 'secondary'}>
                        {user.active ? employersText.turnOff : employersText.turnOn}
                    </SubmitButton>
                </form>
            </div>
        </li>
    );
}

function AddUserForm({ employerId }: { employerId: number }) {
    const form = useForm({ name: '', email: '', phone: '' });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('admin.employers.users.store', employerId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
            },
        });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-6 border-t border-border pt-6">
            <h3 className="text-card-heading text-ink">{employersText.addUserHeading}</h3>
            <TextField
                id="user-name"
                name="name"
                label={employersText.userNameLabel}
                value={form.data.name}
                onChange={(value) => {
                    form.setData('name', value);
                }}
                error={form.errors.name}
                autoComplete="off"
            />
            <TextField
                id="user-email"
                name="email"
                type="email"
                label={employersText.userEmailLabel}
                value={form.data.email}
                onChange={(value) => {
                    form.setData('email', value);
                }}
                error={form.errors.email}
                autoComplete="off"
            />
            <TextField
                id="user-phone"
                name="phone"
                type="tel"
                label={employersText.userPhoneLabel}
                value={form.data.phone}
                onChange={(value) => {
                    form.setData('phone', value);
                }}
                error={form.errors.phone}
                helper={employersText.userPhoneHelper}
                inputMode="tel"
                autoComplete="off"
            />
            <SubmitButton processing={form.processing}>{employersText.addUserButton}</SubmitButton>
        </form>
    );
}

// One employer: details, payroll settings, portal users and pricing (PHASES.md P1-X1 to
// P1-X3 and P1-C4).
export default function EmployerShow({ employer, users, pricing, today }: Props) {
    const { errors } = usePage().props;
    const payroll = employer.repaymentMethod === 'payroll_deduction';

    return (
        <AdminLayout title={employer.name}>
            <div className="max-w-5xl space-y-6">
                <Link
                    href={route('admin.employers.index')}
                    className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    {employersText.backToList}
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-page-title text-ink">{employer.name}</h1>
                    <StatusBadge tone={employer.status === 'active' ? 'success' : 'neutral'}>
                        {employersText.statuses[employer.status]}
                    </StatusBadge>
                </div>
                <StatusMessage />

                <section aria-labelledby="settings-heading" className={panel}>
                    <h2 id="settings-heading" className="text-section-heading text-ink">
                        {employersText.settingsHeading}
                    </h2>
                    <dl className="grid gap-4 md:grid-cols-3">
                        <Detail label={employersText.mouReferenceLabel} value={employer.mouReference} />
                        <Detail label={employersText.mouStartLabel} value={employer.mouStartDate} />
                        <Detail label={employersText.mouEndLabel} value={employer.mouEndDate ?? ''} />
                        <Detail
                            label={employersText.methodLabel}
                            value={employersText.methods[employer.repaymentMethod]}
                        />
                        <Detail label={employersText.paydayLabel} value={String(employer.paydayDay)} />
                        {payroll && (
                            <Detail label={employersText.maxTenureLabel} value={String(employer.maxTenureMonths)} />
                        )}
                        {payroll && (
                            <Detail label={employersText.cutoffLabel} value={String(employer.payrollCutoffDays)} />
                        )}
                        <Detail
                            label={employersText.contractLabel}
                            value={employersText.contractRules[employer.contractExpiryRule]}
                        />
                    </dl>
                    <ButtonLink href={route('admin.employers.edit', employer.id)} variant="secondary">
                        {employersText.editButton}
                    </ButtonLink>
                </section>

                <section aria-labelledby="users-heading" className={panel}>
                    <h2 id="users-heading" className="text-section-heading text-ink">
                        {employersText.usersHeading}
                    </h2>
                    <p className="text-body text-ink">{employersText.usersIntro}</p>
                    {errors.users !== undefined && <p className="text-body text-danger">{errors.users}</p>}
                    {users.length === 0 ? (
                        <p className="text-body text-ink-muted">{employersText.noUsers}</p>
                    ) : (
                        <ul className="space-y-3">
                            {users.map((user) => (
                                <UserRow key={user.id} user={user} />
                            ))}
                        </ul>
                    )}
                    <AddUserForm employerId={employer.id} />
                </section>

                <section aria-labelledby="pricing-heading" className={panel}>
                    <h2 id="pricing-heading" className="text-section-heading text-ink">
                        {employersText.pricingHeading}
                    </h2>
                    <p className="text-body text-ink">{employersText.pricingIntro}</p>
                    <PricingVersionsTable versions={pricing} />
                    <div className="border-t border-border pt-6">
                        <PricingVersionForm
                            action={route('admin.employers.pricing.store', employer.id)}
                            today={today}
                        />
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
