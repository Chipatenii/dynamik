import { useForm } from '@inertiajs/react';
import { useId, useState } from 'react';
import { type Confirmation, useConfirm } from '@/components/confirm-dialog';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';
const dangerButton = `inline-flex min-h-11 w-full items-center justify-center rounded-md border py-2 text-center sm:w-auto border-danger bg-white px-6 text-body font-semibold text-danger ${focusRing}`;
const secondaryButton = `inline-flex min-h-11 w-full items-center justify-center rounded-md border py-2 text-center sm:w-auto border-emerald bg-white px-6 text-body font-semibold text-emerald hover:border-emerald-dark hover:text-emerald-dark ${focusRing}`;

// A step that needs a reason, such as declining an advance or a failed payout. The button
// opens the reason field first, so it is never done by one stray tap, and once a reason is
// given the "Are you sure?" step comes before it is saved (PHASES.md P1-R2). Without a
// reason the server's message asks for one.
export function ReasonForm({
    label,
    fieldLabel,
    cancelLabel,
    action,
    confirmation,
}: {
    label: string;
    fieldLabel: string;
    cancelLabel: string;
    action: string;
    confirmation: Omit<Confirmation, 'button' | 'variant'>;
}) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const { ask, dialog } = useConfirm();

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => {
                    setOpen(true);
                }}
                className={dangerButton}
            >
                {label}
            </button>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const save = () => {
                    form.post(action, { preserveScroll: true });
                };

                if (form.data.reason.trim() === '') save();
                else ask({ ...confirmation, button: label, variant: 'danger' }, save);
            }}
            noValidate
            className="w-full space-y-3"
        >
            <label htmlFor={`${id}-reason`} className="block text-body text-ink">
                {fieldLabel}
            </label>
            <textarea
                id={`${id}-reason`}
                name="reason"
                rows={3}
                maxLength={500}
                value={form.data.reason}
                onChange={(event) => {
                    form.setData('reason', event.target.value);
                }}
                aria-invalid={form.errors.reason !== undefined}
                aria-describedby={form.errors.reason === undefined ? undefined : `${id}-error`}
                className={`block w-full rounded-sm border bg-white p-3 text-body text-ink ${focusRing} ${form.errors.reason === undefined ? 'border-border' : 'border-danger'}`}
            />
            {form.errors.reason !== undefined && (
                <p id={`${id}-error`} className="text-caption text-danger">
                    {form.errors.reason}
                </p>
            )}
            <FormActions>
                <SubmitButton processing={form.processing} variant="danger">
                    {label}
                </SubmitButton>
                <button
                    type="button"
                    onClick={() => {
                        setOpen(false);
                    }}
                    className={secondaryButton}
                >
                    {cancelLabel}
                </button>
            </FormActions>
            {dialog}
        </form>
    );
}
