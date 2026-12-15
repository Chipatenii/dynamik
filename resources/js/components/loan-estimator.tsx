import { useHttp } from '@inertiajs/react';
import { type SubmitEvent, useEffect, useId, useReducer, useRef } from 'react';
import { SubmitButton } from '@/components/form/submit-button';
import { chargeLabels, salaryAdvances } from '@/content/site';
import { estimateState, type Estimate } from '@/lib/estimate-state';
import { estimatorText } from '@/content/ui';

type RepaymentType = 'payroll' | 'direct';

type EstimateForm = {
    repayment_type: RepaymentType;
    amount: string;
    tenure_months: string;
    payday: string;
    repayment_date: string;
};

type Props = {
    earliestDate: string;
    latestDate: string;
    maxTenureMonths: number;
};

// Keeps digits and one decimal point with up to two decimals (BRAND_UI.md section 5, Forms).
// This only tidies what is typed. The server reads and checks the amount.
function tidyAmount(value: string): string {
    const [whole = '', ...decimals] = value.replace(/[^\d.]/g, '').split('.');

    return decimals.length === 0 ? whole : `${whole}.${decimals.join('').slice(0, 2)}`;
}

// CONTENT.md section 4 product names.
const payrollTitle = salaryAdvances.options[0]?.title ?? '';
const directTitle = salaryAdvances.options[1]?.title ?? '';

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function fieldStyle(error: string | undefined): string {
    return `mt-2 block h-11 w-full min-w-0 rounded-sm border bg-white px-3 text-body text-ink ${focusRing} ${
        error === undefined ? 'border-border' : 'border-danger'
    }`;
}

function FieldError({ id, error }: { id: string; error: string | undefined }) {
    return error === undefined ? null : (
        <p id={id} className="mt-2 text-caption text-danger">
            {error}
        </p>
    );
}

function Row({ label, value, emphasis = false }: { label: string; value: string; emphasis?: boolean }) {
    return (
        <div className="grid gap-1 py-3 sm:grid-cols-2 sm:items-baseline sm:gap-4">
            <dt className="text-body text-ink">{label}</dt>
            <dd
                className={`wrap-anywhere text-ink tabular-nums sm:text-right ${emphasis ? 'text-amount' : 'text-body'}`}
            >
                {value}
            </dd>
        </div>
    );
}

export function LoanEstimator({ earliestDate, latestDate, maxTenureMonths }: Props) {
    const id = useId();
    const [state, dispatch] = useReducer(estimateState, { status: 'idle' });
    const sequence = useRef(0);
    const panel = useRef<HTMLFormElement>(null);
    const form = useHttp<EstimateForm, Estimate>({
        repayment_type: 'payroll',
        amount: '',
        tenure_months: '1',
        payday: '',
        repayment_date: '',
    });

    const errors = state.status === 'invalid' ? state.errors : {};
    const estimate = state.status === 'success' ? state.estimate : null;
    useEffect(() => {
        if (state.status === 'invalid') panel.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [state]);
    const payroll = form.data.repayment_type === 'payroll';
    const months = Array.from({ length: maxTenureMonths }, (_, index) => index + 1);
    const days = Array.from({ length: 31 }, (_, index) => index + 1);

    function edit<K extends keyof EstimateForm>(field: K, value: EstimateForm[K]) {
        if (value === form.data[field]) return;
        dispatch({ type: 'edit' });
        if (state.status === 'pending') form.cancel();
        form.setData((data) => ({ ...data, [field]: value }));
    }

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        if (state.status === 'pending') return;

        const request = ++sequence.current;
        dispatch({ type: 'submit', request });
        void form
            .post(route('salary-advances.estimate'), {
                onSuccess: (quote) => {
                    dispatch({ type: 'finish', request, feedback: { status: 'success', estimate: quote } });
                },
                onError: (messages) => {
                    dispatch({ type: 'finish', request, feedback: { status: 'invalid', errors: messages } });
                },
            })
            .catch(() => {
                dispatch({ type: 'finish', request, feedback: { status: 'failed' } });
            });
    }

    return (
        <form
            ref={panel}
            onSubmit={submit}
            noValidate
            className="rounded-lg border border-border bg-white p-4 sm:p-6 md:p-8"
        >
            <fieldset>
                <legend className="text-body text-ink">{salaryAdvances.howYouRepayLabel}</legend>
                <div className="mt-2 flex flex-wrap gap-x-6">
                    {(['payroll', 'direct'] as const).map((type) => (
                        <label key={type} className="flex min-h-11 items-center gap-3 text-body text-ink">
                            <input
                                type="radio"
                                name="repayment_type"
                                value={type}
                                checked={form.data.repayment_type === type}
                                aria-invalid={errors.repayment_type !== undefined}
                                aria-describedby={errors.repayment_type === undefined ? undefined : `${id}-type-error`}
                                onChange={() => {
                                    edit('repayment_type', type);
                                }}
                                className={`size-5 accent-emerald ${focusRing}`}
                            />
                            {type === 'payroll' ? payrollTitle : directTitle}
                        </label>
                    ))}
                </div>
                <FieldError id={`${id}-type-error`} error={errors.repayment_type} />
            </fieldset>

            <div className="mt-6 grid gap-6 md:grid-cols-3">
                <div>
                    <label htmlFor={`${id}-amount`} className="block text-body text-ink">
                        {estimatorText.amountLabel}
                    </label>
                    {/* The border sits on the input itself, so the input is the full 44 px touch target
                        (BRAND_UI.md section 5) and lines up with the selects beside it. */}
                    <div className="mt-2 flex rounded-sm focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-emerald">
                        <span
                            id={`${id}-currency`}
                            className={`flex h-11 items-center rounded-l-sm border border-r-0 bg-white px-3 text-body text-ink-muted ${
                                errors.amount === undefined ? 'border-border' : 'border-danger'
                            }`}
                        >
                            {estimatorText.currency}
                        </span>
                        <input
                            id={`${id}-amount`}
                            name="amount"
                            inputMode="decimal"
                            autoComplete="off"
                            value={form.data.amount}
                            onChange={(event) => {
                                edit('amount', tidyAmount(event.target.value));
                            }}
                            aria-invalid={errors.amount !== undefined}
                            aria-describedby={`${id}-currency${errors.amount === undefined ? '' : ` ${id}-amount-error`}`}
                            className={`h-11 w-full min-w-0 rounded-r-sm border bg-white px-3 text-body text-ink tabular-nums focus:outline-none ${
                                errors.amount === undefined ? 'border-border' : 'border-danger'
                            }`}
                        />
                    </div>
                    <FieldError id={`${id}-amount-error`} error={errors.amount} />
                </div>

                {payroll ? (
                    <>
                        <div>
                            <label htmlFor={`${id}-tenure`} className="block text-body text-ink">
                                {estimatorText.tenureLabel}
                            </label>
                            <select
                                id={`${id}-tenure`}
                                name="tenure_months"
                                value={form.data.tenure_months}
                                onChange={(event) => {
                                    edit('tenure_months', event.target.value);
                                }}
                                aria-invalid={errors.tenure_months !== undefined}
                                aria-describedby={errors.tenure_months === undefined ? undefined : `${id}-tenure-error`}
                                className={fieldStyle(errors.tenure_months)}
                            >
                                {months.map((month) => (
                                    <option key={month} value={String(month)}>
                                        {`${String(month)} ${month === 1 ? estimatorText.month : estimatorText.months}`}
                                    </option>
                                ))}
                            </select>
                            <FieldError id={`${id}-tenure-error`} error={errors.tenure_months} />
                        </div>
                        <div>
                            <label htmlFor={`${id}-payday`} className="block text-body text-ink">
                                {estimatorText.paydayLabel}
                            </label>
                            <select
                                id={`${id}-payday`}
                                name="payday"
                                value={form.data.payday}
                                onChange={(event) => {
                                    edit('payday', event.target.value);
                                }}
                                aria-invalid={errors.payday !== undefined}
                                aria-describedby={
                                    errors.payday === undefined
                                        ? `${id}-payday-helper`
                                        : `${id}-payday-helper ${id}-payday-error`
                                }
                                className={fieldStyle(errors.payday)}
                            >
                                <option value="">{estimatorText.paydayChoose}</option>
                                {days.map((day) => (
                                    <option key={day} value={String(day)}>
                                        {String(day)}
                                    </option>
                                ))}
                            </select>
                            <p id={`${id}-payday-helper`} className="mt-2 text-caption text-ink-muted">
                                {estimatorText.paydayHelper}
                            </p>
                            <FieldError id={`${id}-payday-error`} error={errors.payday} />
                        </div>
                    </>
                ) : (
                    <div>
                        <label htmlFor={`${id}-date`} className="block text-body text-ink">
                            {estimatorText.dateLabel}
                        </label>
                        <input
                            id={`${id}-date`}
                            name="repayment_date"
                            type="date"
                            min={earliestDate}
                            max={latestDate}
                            value={form.data.repayment_date}
                            onChange={(event) => {
                                edit('repayment_date', event.target.value);
                            }}
                            aria-invalid={errors.repayment_date !== undefined}
                            aria-describedby={errors.repayment_date === undefined ? undefined : `${id}-date-error`}
                            className={fieldStyle(errors.repayment_date)}
                        />
                        <FieldError id={`${id}-date-error`} error={errors.repayment_date} />
                    </div>
                )}
            </div>

            <div className="mt-6">
                <SubmitButton processing={state.status === 'pending'}>{estimatorText.button}</SubmitButton>
            </div>

            <div aria-live="polite">
                {state.status === 'failed' && <p className="mt-6 text-body text-danger">{estimatorText.failed}</p>}

                {estimate !== null && (
                    <div className="mt-8 border-t border-border pt-6">
                        <p className="inline-flex rounded-sm bg-sky-tint px-2 py-1 text-caption text-ink">
                            {estimatorText.indicative}
                        </p>
                        <dl className="mt-4 divide-y divide-border">
                            <Row label={chargeLabels.amount} value={estimate.amount} />
                            <Row label={chargeLabels.applicationFee} value={estimate.applicationFee} />
                            <Row label={chargeLabels.youReceive} value={estimate.youReceive} />
                            <Row label={chargeLabels.charges} value={estimate.charges} />
                            {estimate.monthlyRepayment !== null && (
                                <Row label={chargeLabels.monthlyRepayment} value={estimate.monthlyRepayment} />
                            )}
                            <Row label={chargeLabels.totalRepayment} value={estimate.totalRepayment} emphasis />
                            <Row label={chargeLabels.firstRepaymentDate} value={estimate.firstRepaymentDate} />
                        </dl>
                    </div>
                )}
            </div>
        </form>
    );
}
