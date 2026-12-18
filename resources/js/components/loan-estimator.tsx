import { useEffect, useId, useRef } from 'react';
import type { useLoanEstimate } from '@/lib/use-loan-estimate';
import { SubmitButton } from '@/components/form/submit-button';
import { chargeLabels, salaryAdvances } from '@/content/site';
import { estimatorText } from '@/content/ui';

type Props = {
    model: ReturnType<typeof useLoanEstimate>;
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
    if (emphasis) {
        return (
            <div className="mb-2 rounded-md bg-emerald-tint px-4 py-3 sm:p-6">
                <dt className="text-body text-ink">{label}</dt>
                <dd className="mt-1 text-section-heading wrap-anywhere text-emerald-dark tabular-nums sm:text-amount">
                    {value}
                </dd>
            </div>
        );
    }

    return (
        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-border py-3 text-body last:border-0 sm:col-span-2">
            <dt className="text-ink-muted">{label}</dt>
            <dd className="ml-auto text-right wrap-anywhere text-ink tabular-nums">{value}</dd>
        </div>
    );
}

export function LoanEstimator({ model, earliestDate, latestDate, maxTenureMonths }: Props) {
    const id = useId();
    const { panel, data, edit, submit, errors, estimate, status } = model;
    const results = useRef<HTMLDListElement>(null);

    // Only reveal the totals if the visitor is still at the form. Disabling
    // the submit button during a request can move focus back to the body.
    useEffect(() => {
        if (!estimate || !panel.current) return;
        const active = document.activeElement;
        if (active !== document.body && !panel.current.contains(active)) return;
        const button = panel.current.querySelector<HTMLButtonElement>('button[type="submit"]');
        const origin = active === document.body ? button : active;
        const bounds = origin?.getBoundingClientRect();
        if (!bounds || bounds.bottom <= 0 || bounds.top >= window.innerHeight) return;

        const total = results.current?.children[1];
        if (total && total.getBoundingClientRect().bottom > window.innerHeight) {
            button?.focus({ preventScroll: true });
            total.scrollIntoView({ block: 'nearest' });
        } else if (active === document.body) {
            button?.focus({ preventScroll: true });
        }
    }, [estimate, panel]);

    const payroll = data.repayment_type === 'payroll';
    const months = Array.from({ length: maxTenureMonths }, (_, index) => index + 1);
    const days = Array.from({ length: 31 }, (_, index) => index + 1);

    return (
        <form
            ref={panel}
            onSubmit={submit}
            noValidate
            className="rounded-lg border border-border bg-white p-4 sm:p-6 md:p-8"
        >
            <fieldset className="min-w-0">
                <legend className="text-card-heading text-ink">{salaryAdvances.howYouRepayLabel}</legend>
                <div className="mt-4 grid gap-2 sm:grid-cols-2 sm:gap-4">
                    {(['payroll', 'direct'] as const).map((type) => (
                        <label
                            key={type}
                            className={`flex min-h-11 cursor-pointer items-center gap-3 rounded-md border px-3 py-3 text-body text-ink motion-safe:transition-colors ${data.repayment_type === type ? 'border-emerald bg-emerald-tint' : 'border-border bg-white hover:bg-surface'}`}
                        >
                            <input
                                type="radio"
                                name="repayment_type"
                                value={type}
                                checked={data.repayment_type === type}
                                aria-invalid={errors.repayment_type !== undefined}
                                aria-describedby={errors.repayment_type === undefined ? undefined : `${id}-type-error`}
                                onChange={() => {
                                    edit('repayment_type', type);
                                }}
                                className={`size-5 shrink-0 accent-emerald ${focusRing}`}
                            />
                            {type === 'payroll' ? payrollTitle : directTitle}
                        </label>
                    ))}
                </div>
                <FieldError id={`${id}-type-error`} error={errors.repayment_type} />
            </fieldset>

            <div className={`mt-6 grid gap-4 sm:gap-6 ${payroll ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>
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
                            value={data.amount}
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
                                value={data.tenure_months}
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
                                value={data.payday}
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
                            value={data.repayment_date}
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

            <div className="mt-6 flex flex-col items-center gap-3 sm:flex-row sm:gap-4">
                <SubmitButton processing={status === 'pending'}>{estimatorText.button}</SubmitButton>
                <p className="text-caption text-ink-muted">{estimatorText.indicative}</p>
            </div>

            <div aria-live="polite" aria-atomic="true" aria-busy={status === 'pending'}>
                {status === 'failed' && <p className="mt-6 text-body text-danger">{estimatorText.failed}</p>}

                {estimate !== null && (
                    <dl ref={results} className="mt-6 grid gap-x-4 border-t border-border pt-6 sm:grid-cols-2">
                        <Row label={chargeLabels.youReceive} value={estimate.youReceive} emphasis />
                        <Row label={chargeLabels.totalRepayment} value={estimate.totalRepayment} emphasis />
                        <Row label={chargeLabels.amount} value={estimate.amount} />
                        <Row label={chargeLabels.applicationFee} value={estimate.applicationFee} />
                        <Row label={chargeLabels.charges} value={estimate.charges} />
                        {estimate.monthlyRepayment !== null && (
                            <Row label={chargeLabels.monthlyRepayment} value={estimate.monthlyRepayment} />
                        )}
                        {/* Any change to the form clears the estimate, so the repayment type on the
                            form is always the one these figures were worked out for (PHASES.md P1-R1). */}
                        <Row
                            label={payroll ? chargeLabels.firstRepaymentDate : chargeLabels.repaymentDate}
                            value={estimate.firstRepaymentDate}
                        />
                    </dl>
                )}
            </div>
        </form>
    );
}
