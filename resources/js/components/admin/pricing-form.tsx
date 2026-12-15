import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type SubmitEvent, useEffect, useRef, useState } from 'react';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { pricingText as text } from '@/content/admin';
import { type PricingVersion, rates } from '@/types/pricing';

type Props = {
    action: string;
    today: string;
    current: PricingVersion | null;
};

type Step = 'closed' | 'edit' | 'review';

const button =
    'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md border px-5 text-body font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald disabled:cursor-not-allowed sm:w-auto';
const secondary = `${button} border-emerald bg-white text-emerald-dark hover:bg-emerald-tint`;

// Match the accepted text formats in PricingVersionRequest. The server validates
// the dates, converts the figures and applies the rates only on the final POST.
const percentPattern = '100(\\.0{1,2})?|[0-9]{1,2}(\\.[0-9]{1,2})?';
const amountPattern = '[0-9]{1,9}(\\.[0-9]{1,2})?';

// Format the entered digits only. Never round the preview or change the original input.
function showAmount(value: string) {
    const [whole = '', fraction = ''] = value.split('.');
    const grouped = whole.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return `ZMW ${grouped}.${fraction.padEnd(2, '0')}`;
}

function showDate(value: string) {
    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'Africa/Lusaka',
    }).format(new Date(value));
}

export function PricingForm({ action, today, current }: Props) {
    const [step, setStep] = useState<Step>('closed');
    const form = useForm({
        application_fee_percent: '',
        service_fee_percent: '',
        interest_percent: '',
        limit_share_percent: '',
        min_amount: '',
        effective_from: '',
    });
    const panel = useRef<HTMLFormElement>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const opened = useRef(false);

    useEffect(() => {
        if (step === 'closed') {
            if (opened.current) opener.current?.focus();
            return;
        }
        opened.current = true;
        const target =
            panel.current?.querySelector<HTMLElement>('[aria-invalid="true"]') ?? panel.current?.querySelector('h3');
        target?.focus();
    }, [step]);

    function close() {
        form.reset();
        form.clearErrors();
        setStep('closed');
    }

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        if (step === 'edit') {
            setStep('review');
            return;
        }
        form.post(action, {
            preserveScroll: true,
            onSuccess: close,
            onError: () => {
                setStep('edit');
            },
        });
    }

    if (step === 'closed') {
        return (
            <button
                type="button"
                ref={opener}
                className={`${button} border-emerald bg-emerald text-white hover:bg-emerald-dark`}
                onClick={() => {
                    setStep('edit');
                }}
            >
                <Plus aria-hidden="true" className="size-5" />
                {text.addHeading}
            </button>
        );
    }

    const editing = step === 'edit';
    return (
        <form
            key={step}
            ref={panel}
            onSubmit={submit}
            aria-labelledby="pricing-form-title"
            className="space-y-5 rounded-lg border border-border bg-white p-4 md:p-6"
        >
            <h3 id="pricing-form-title" tabIndex={-1} className="scroll-mt-6 text-card-heading focus:outline-none">
                {editing ? text.addHeading : text.reviewHeading}
            </h3>
            {editing ? (
                <>
                    <p className="max-w-2xl text-body text-ink-muted">{text.help}</p>
                    <div className="grid gap-4 md:grid-cols-2 md:gap-6">
                        {rates.map(({ key, field, label }) => (
                            <TextField
                                key={field}
                                id={`pricing-${field}`}
                                name={field}
                                label={label}
                                unit={key === 'minAmount' ? 'ZMW' : '%'}
                                pattern={key === 'minAmount' ? amountPattern : percentPattern}
                                helper={key === 'limitShare' ? text.limitHelper : undefined}
                                value={form.data[field]}
                                required
                                inputMode="decimal"
                                autoComplete="off"
                                onChange={(value) => {
                                    form.setData(field, value);
                                    form.clearErrors(field);
                                }}
                                error={form.errors[field]}
                            />
                        ))}
                        <TextField
                            id="pricing-effective_from"
                            name="effective_from"
                            type="date"
                            label={text.fromLabel}
                            value={form.data.effective_from}
                            required
                            min={today}
                            onChange={(value) => {
                                form.setData('effective_from', value);
                                form.clearErrors('effective_from');
                            }}
                            error={form.errors.effective_from}
                        />
                    </div>
                </>
            ) : (
                <>
                    <p className="text-body">
                        {text.fromLabel} <strong>{showDate(form.data.effective_from)}</strong>
                    </p>
                    <dl className="divide-y divide-border">
                        {rates.map(({ key, field, label }) => (
                            <div key={key} className="flex flex-wrap items-center gap-3 py-3 tabular-nums">
                                <dt className="w-full text-body font-semibold md:w-auto md:flex-1">
                                    {key === 'limitShare' ? text.limitHeading : label}
                                </dt>
                                {current && (
                                    <dd className="min-w-0 flex-1 text-body wrap-normal text-ink-muted md:text-right">
                                        <span className="block text-caption">{text.current}</span>
                                        {current[key]}
                                    </dd>
                                )}
                                <dd className="min-w-0 flex-1 text-right text-body font-bold wrap-normal text-emerald-dark">
                                    <span className="block text-caption font-normal text-ink-muted">
                                        {text.proposed}
                                    </span>
                                    {key === 'minAmount' ? showAmount(form.data[field]) : `${form.data[field]}%`}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </>
            )}
            <FormActions>
                <SubmitButton processing={form.processing}>{editing ? text.reviewButton : text.addButton}</SubmitButton>
                {!editing && (
                    <button
                        type="button"
                        className={secondary}
                        disabled={form.processing}
                        onClick={() => {
                            setStep('edit');
                        }}
                    >
                        {text.editButton}
                    </button>
                )}
                <button type="button" className={secondary} disabled={form.processing} onClick={close}>
                    {text.cancel}
                </button>
            </FormActions>
        </form>
    );
}
