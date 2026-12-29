import { Link, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type SubmitEvent, useState } from 'react';
import { PricingVersions } from '@/components/admin/pricing-versions';
import type { PricingVersion } from '@/types/pricing';
import { ButtonLink } from '@/components/button-link';
import { useConfirm } from '@/components/confirm-dialog';
import { FileField } from '@/components/form/file-field';
import { StatusMessage } from '@/components/form/status-message';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { employerStatusTones, StatusBadge } from '@/components/status-badge';
import { adminConfirmText, employersText } from '@/content/admin';
import { documentsText } from '@/content/kyc';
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
    status: keyof typeof employersText.statuses;
    maxPortalUsers: number;
    payslipsRequired: boolean;
    bankStatementsRequired: boolean;
    preApprovalFormRequired: boolean;
};

type PortalUser = {
    id: number;
    name: string;
    role: keyof typeof employersText.roles | null;
    email: string | null;
    active: boolean;
    passwordSet: boolean;
    twoFactor: boolean;
};

type Props = {
    employer: Employer & { holdReason: string | null };
    signedMou: { uploadedOn: string; url: string } | null;
    applicationUrl: string | null;
    maxFileMegabytes: number;
    users: PortalUser[];
    pricing: PricingVersion[];
    defaultPricing: PricingVersion | null;
    today: string;
};

const panel = 'space-y-4 rounded-lg border border-border bg-white p-4 md:p-6';
const downloadLink =
    'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border py-2 text-center sm:w-auto border-emerald bg-white px-4 text-body text-emerald hover:border-emerald-dark hover:text-emerald-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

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
    const { ask, dialog } = useConfirm();

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border p-4">
            <div>
                <p className="text-body text-ink">{user.name}</p>
                {user.role !== null && <p className="text-caption text-ink-muted">{employersText.roles[user.role]}</p>}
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
            <FormActions>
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
                            ask(
                                {
                                    action: adminConfirmText.resetTwoFactor,
                                    name: user.name,
                                    button: employersText.resetTwoFactor,
                                    variant: 'danger',
                                },
                                () => {
                                    reset.post(route('admin.employer-users.reset-two-factor', user.id), {
                                        preserveScroll: true,
                                    });
                                },
                            );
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
                        ask(
                            {
                                action: user.active ? adminConfirmText.turnOffAccess : adminConfirmText.turnOnAccess,
                                name: user.name,
                                button: user.active ? employersText.turnOff : employersText.turnOn,
                                variant: user.active ? 'danger' : 'primary',
                            },
                            () => {
                                toggle.put(route('admin.employer-users.update', user.id), { preserveScroll: true });
                            },
                        );
                    }}
                >
                    <SubmitButton processing={toggle.processing} variant={user.active ? 'danger' : 'secondary'}>
                        {user.active ? employersText.turnOff : employersText.turnOn}
                    </SubmitButton>
                </form>
            </FormActions>
            {dialog}
        </li>
    );
}

// Uploading or replacing the signed MOU (PHASES.md P1-D5). Optional for employers added
// directly, required when an employer is set up from an application.
function SignedMouForm({
    employerId,
    replacing,
    maxFileMegabytes,
}: {
    employerId: number;
    replacing: boolean;
    maxFileMegabytes: number;
}) {
    // A new key empties the file input after an upload.
    const [inputKey, setInputKey] = useState(0);
    const form = useForm<{ signed_mou: File | null }>({ signed_mou: null });

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(route('admin.employers.mou.store', employerId), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setInputKey((key) => key + 1);
            },
        });
    }

    return (
        <form onSubmit={submit} noValidate className="space-y-4 border-t border-border pt-6">
            <FileField
                key={inputKey}
                id="signed_mou"
                name="signed_mou"
                label={employersText.signedMouLabel}
                onChange={(file) => {
                    form.setData('signed_mou', file);
                }}
                error={form.errors.signed_mou}
                helper={`${documentsText.fileHelperStart} ${String(maxFileMegabytes)} ${documentsText.fileHelperEnd}`}
            />
            <SubmitButton processing={form.processing} variant="secondary">
                {replacing ? employersText.replaceMouButton : employersText.uploadMouButton}
            </SubmitButton>
        </form>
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

// One employer: details, payroll settings, signed MOU, portal users and pricing (PHASES.md
// P1-X1 to P1-X3, P1-C4 and P1-D5).
export default function EmployerShow({
    employer,
    signedMou,
    applicationUrl,
    maxFileMegabytes,
    users,
    pricing,
    defaultPricing,
    today,
}: Props) {
    const { errors, staff } = usePage().props;
    const payroll = employer.repaymentMethod === 'payroll_deduction';
    const documents = [
        employer.payslipsRequired ? employersText.documents.payslips_required.label : null,
        employer.bankStatementsRequired ? employersText.documents.bank_statements_required.label : null,
        employer.preApprovalFormRequired ? employersText.documents.pre_approval_form_required.label : null,
    ].filter((label) => label !== null);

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
                    <StatusBadge tone={employerStatusTones[employer.status]}>
                        {employersText.statuses[employer.status]}
                    </StatusBadge>
                </div>
                <StatusMessage />
                {employer.holdReason !== null && (
                    <div className="space-y-3 rounded-md border border-danger bg-white p-4">
                        <p className="text-body text-ink">{employer.holdReason}</p>
                        <ButtonLink href={route('admin.employer-holds.index')} variant="secondary">
                            {employersText.holdsLink}
                        </ButtonLink>
                    </div>
                )}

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
                        <Detail label={employersText.maxPortalUsersLabel} value={String(employer.maxPortalUsers)} />
                        <div className="md:col-span-2">
                            <dt className="text-caption text-ink-muted">{employersText.documentsHeading}</dt>
                            {(documents.length === 0 ? [employersText.documentsNone] : documents).map((label) => (
                                <dd key={label} className="text-body text-ink">
                                    {label}
                                </dd>
                            ))}
                        </div>
                    </dl>
                    <FormActions>
                        <ButtonLink href={route('admin.employers.edit', employer.id)} variant="secondary">
                            {employersText.editButton}
                        </ButtonLink>
                        {applicationUrl !== null && (
                            <ButtonLink href={applicationUrl} variant="secondary">
                                {employersText.applicationLink}
                            </ButtonLink>
                        )}
                    </FormActions>
                </section>

                <section aria-labelledby="mou-heading" className={panel}>
                    <h2 id="mou-heading" className="text-section-heading text-ink">
                        {employersText.signedMouHeading}
                    </h2>
                    {signedMou === null ? (
                        <p className="text-body text-ink-muted">{employersText.signedMouNone}</p>
                    ) : (
                        <div className="space-y-3">
                            <p className="text-caption text-ink-muted tabular-nums">{`${employersText.signedMouUploadedOn} ${signedMou.uploadedOn}`}</p>
                            {/* A plain link, so the browser downloads the file. The signed address expires after a few minutes. */}
                            <a href={signedMou.url} className={downloadLink}>
                                <Download aria-hidden="true" className="size-4" />
                                {employersText.downloadMou}
                            </a>
                        </div>
                    )}
                    <SignedMouForm
                        employerId={employer.id}
                        replacing={signedMou !== null}
                        maxFileMegabytes={maxFileMegabytes}
                    />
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

                <section aria-labelledby="pricing-heading" className="space-y-4">
                    <h2 id="pricing-heading" className="text-section-heading text-ink">
                        {employersText.pricingHeading}
                    </h2>
                    <p className="text-body text-ink">{employersText.pricingIntro}</p>
                    <PricingVersions
                        versions={pricing}
                        defaultPricing={defaultPricing}
                        action={
                            staff?.permissions.includes('manage pricing')
                                ? route('admin.employers.pricing.store', employer.id)
                                : null
                        }
                        today={today}
                    />
                </section>
            </div>
        </AdminLayout>
    );
}
