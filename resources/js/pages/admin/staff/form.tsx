import { Link, useForm, usePage } from '@inertiajs/react';
import type { SubmitEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { adminConfirmText, staffAdminText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import { type StaffRole, staffRoleLabel } from '@/types/staff';

type Member = {
    id: number;
    name: string;
    email: string | null;
    role: StaffRole | null;
    canApproveEmployers: boolean;
    active: boolean;
    twoFactor: boolean;
};

type Props = {
    member: Member | null;
    roles: StaffRole[];
};

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function MemberActions({ member }: { member: Member }) {
    const { errors } = usePage().props;
    const link = useForm({});
    const reset = useForm({});
    const { ask, dialog } = useConfirm();

    return (
        <section className="space-y-4 rounded-lg border border-border bg-white p-4 md:p-6">
            {(errors.link ?? errors.twoFactor) !== undefined && (
                <p className="text-caption text-danger">{errors.link ?? errors.twoFactor}</p>
            )}
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    link.post(route('admin.staff.link', member.id), { preserveScroll: true });
                }}
            >
                <SubmitButton processing={link.processing} variant="secondary">
                    {staffAdminText.sendLink}
                </SubmitButton>
            </form>
            {member.twoFactor && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        ask(
                            {
                                action: adminConfirmText.resetTwoFactor,
                                name: member.name,
                                button: staffAdminText.resetTwoFactor,
                                variant: 'danger',
                            },
                            () => {
                                reset.post(route('admin.staff.reset-two-factor', member.id), { preserveScroll: true });
                            },
                        );
                    }}
                    className="space-y-2"
                >
                    <SubmitButton processing={reset.processing} variant="danger">
                        {staffAdminText.resetTwoFactor}
                    </SubmitButton>
                    <p className="text-caption text-ink-muted">{staffAdminText.resetTwoFactorHelper}</p>
                </form>
            )}
            {dialog}
        </section>
    );
}

// Adding or changing a staff member (PHASES.md P1-09).
export default function StaffForm({ member, roles }: Props) {
    const form = useForm({
        name: member?.name ?? '',
        email: member?.email ?? '',
        role: member?.role ?? '',
        can_approve_employers: member?.canApproveEmployers ?? false,
        active: member?.active ?? true,
    });
    const heading = member === null ? staffAdminText.createHeading : staffAdminText.editHeading;
    const { ask, dialog } = useConfirm();

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();

        if (member === null) {
            form.post(route('admin.staff.store'));
            return;
        }

        const save = () => {
            form.put(route('admin.staff.update', member.id));
        };

        // Turning off a staff member's access blocks them, so it asks first (PHASES.md P1-R2).
        if (member.active && !form.data.active) {
            ask(
                {
                    action: adminConfirmText.turnOffAccess,
                    name: member.name,
                    button: staffAdminText.saveButton,
                    variant: 'danger',
                },
                save,
            );
        } else {
            save();
        }
    }

    return (
        <AdminLayout title={heading}>
            <div className="max-w-2xl space-y-6">
                <Link
                    href={route('admin.staff.index')}
                    className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                >
                    {staffAdminText.backToList}
                </Link>
                <h1 className="text-page-title text-ink">{heading}</h1>
                <StatusMessage />
                <form
                    onSubmit={submit}
                    noValidate
                    className="space-y-6 rounded-lg border border-border bg-white p-4 md:p-6"
                >
                    <TextField
                        id="name"
                        name="name"
                        label={staffAdminText.nameLabel}
                        value={form.data.name}
                        onChange={(value) => {
                            form.setData('name', value);
                        }}
                        error={form.errors.name}
                        autoComplete="off"
                    />
                    {member === null ? (
                        <TextField
                            id="email"
                            name="email"
                            type="email"
                            label={staffAdminText.emailLabel}
                            value={form.data.email}
                            onChange={(value) => {
                                form.setData('email', value);
                            }}
                            error={form.errors.email}
                            helper={staffAdminText.emailHelper}
                            autoComplete="off"
                        />
                    ) : (
                        <div>
                            <p className="text-caption text-ink-muted">{staffAdminText.emailLabel}</p>
                            <p className="text-body break-all text-ink">{member.email}</p>
                        </div>
                    )}
                    <fieldset>
                        <legend className="text-body text-ink">{staffAdminText.roleLabel}</legend>
                        <div className="mt-2 space-y-2">
                            {roles.map((role) => (
                                <label key={role} className="flex min-h-11 items-center gap-3 text-body text-ink">
                                    <input
                                        type="radio"
                                        name="role"
                                        value={role}
                                        checked={form.data.role === role}
                                        onChange={() => {
                                            form.setData('role', role);
                                        }}
                                        className={`size-5 accent-emerald ${focusRing}`}
                                    />
                                    {staffRoleLabel(role)}
                                </label>
                            ))}
                        </div>
                        {form.errors.role !== undefined && (
                            <p className="mt-2 text-caption text-danger">{form.errors.role}</p>
                        )}
                    </fieldset>
                    <div>
                        <label className="flex min-h-11 items-center gap-3 text-body text-ink">
                            <input
                                type="checkbox"
                                name="can_approve_employers"
                                checked={form.data.can_approve_employers}
                                onChange={(event) => {
                                    form.setData('can_approve_employers', event.target.checked);
                                }}
                                aria-describedby="can_approve_employers-helper"
                                className={`size-5 accent-emerald ${focusRing}`}
                            />
                            {staffAdminText.approveEmployersLabel}
                        </label>
                        <p id="can_approve_employers-helper" className="text-caption text-ink-muted">
                            {staffAdminText.approveEmployersHelper}
                        </p>
                        {form.errors.can_approve_employers !== undefined && (
                            <p className="mt-2 text-caption text-danger">{form.errors.can_approve_employers}</p>
                        )}
                    </div>
                    {member !== null && (
                        <div>
                            <label className="flex min-h-11 items-center gap-3 text-body text-ink">
                                <input
                                    type="checkbox"
                                    name="active"
                                    checked={form.data.active}
                                    onChange={(event) => {
                                        form.setData('active', event.target.checked);
                                    }}
                                    className={`size-5 accent-emerald ${focusRing}`}
                                />
                                {staffAdminText.activeLabel}
                            </label>
                            <p className="text-caption text-ink-muted">{staffAdminText.activeHelper}</p>
                            {form.errors.active !== undefined && (
                                <p className="mt-2 text-caption text-danger">{form.errors.active}</p>
                            )}
                        </div>
                    )}
                    <SubmitButton processing={form.processing}>
                        {member === null ? staffAdminText.createButton : staffAdminText.saveButton}
                    </SubmitButton>
                    {dialog}
                </form>
                {member !== null && <MemberActions member={member} />}
            </div>
        </AdminLayout>
    );
}
