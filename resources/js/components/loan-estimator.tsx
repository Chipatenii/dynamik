import { useHttp } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type SubmitEvent, useId, useState } from 'react';
import { chargeLabels } from '@/content/site';
import { estimatorText } from '@/content/ui';

type EstimateForm = {
    amount: string;
    repayment_date: string;
};

// Every amount arrives already formatted by the server's LoanCalculator and
// MoneyFormatter. This component never works out or formats money itself
// (CLAUDE.md section 4, rule 6).
type Estimate = {
    amount: string;
    serviceFee: string;
    youReceive: string;
    interest: string;
    totalToRepay: string;
    repaymentDate: string;
};

type Props = {
    earliestDate: string;
    latestDate: string;
};

// Keeps digits and one decimal point with up to two decimals (BRAND_UI.md section 5, Forms).
// This only tidies what is typed. The server reads and checks the amount.
function tidyAmount(value: string): string {
    const [whole = '', ...decimals] = value.replace(/[^\d.]/g, '').split('.');

    return decimals.length === 0 ? whole : `${whole}.${decimals.join('').slice(0, 2)}`;
}

const focusRing = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function Row({ label, value, emphasis = false }: { label: string; value: string; emphasis?: boolean }) {
    return (
        <div className="flex items-baseline justify-between gap-4 py-3">
            <dt className="text-body text-ink">{label}</dt>
            <dd className={`text-right text-ink tabular-nums ${emphasis ? 'text-amount' : 'text-body'}`}>{value}</dd>
        </div>
    );
}

export function LoanEstimator({ earliestDate, latestDate }: Props) {
    const id = useId();
    const [failed, setFailed] = useState(false);
    const form = useHttp<EstimateForm, Estimate>({ amount: '', repayment_date: '' });

    const amountError = form.errors.amount;
    const dateError = form.errors.repayment_date;
    const estimate = !failed && !form.hasErrors ? form.response : null;

    function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        setFailed(false);

        void form.post(route('salary-advances.estimate')).catch(() => {
            setFailed(true);
        });
    }

    return (
        <form onSubmit={submit} noValidate className="rounded-lg border border-border bg-white p-6 md:p-8">
            <div className="grid gap-6 md:grid-cols-2">
                <div>
                    <label htmlFor={`${id}-amount`} className="block text-body text-ink">
                        {estimatorText.amountLabel}
                    </label>
                    <div
                        className={`mt-2 flex h-11 rounded-sm border bg-white focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-emerald ${
                            amountError === undefined ? 'border-border' : 'border-danger'
                        }`}
                    >
                        <span
                            id={`${id}-currency`}
                            className="flex items-center border-r border-border px-3 text-body text-ink-muted"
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
                                form.setData('amount', tidyAmount(event.target.value));
                            }}
                            aria-invalid={amountError !== undefined}
                            aria-describedby={`${id}-currency${amountError === undefined ? '' : ` ${id}-amount-error`}`}
                            className="w-full min-w-0 rounded-r-sm px-3 text-body text-ink tabular-nums focus:outline-none"
                        />
                    </div>
                    {amountError !== undefined && (
                        <p id={`${id}-amount-error`} className="mt-2 text-caption text-danger">
                            {amountError}
                        </p>
                    )}
                </div>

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
                            form.setData('repayment_date', event.target.value);
                        }}
                        aria-invalid={dateError !== undefined}
                        aria-describedby={dateError === undefined ? undefined : `${id}-date-error`}
                        className={`mt-2 block h-11 w-full rounded-sm border bg-white px-3 text-body text-ink ${focusRing} ${
                            dateError === undefined ? 'border-border' : 'border-danger'
                        }`}
                    />
                    {dateError !== undefined && (
                        <p id={`${id}-date-error`} className="mt-2 text-caption text-danger">
                            {dateError}
                        </p>
                    )}
                </div>
            </div>

            {/* BRAND_UI.md section 5: an async button shows a spinner, keeps its width and is disabled while working. */}
            <button
                type="submit"
                disabled={form.processing}
                aria-busy={form.processing}
                className={`relative mt-6 inline-flex min-h-11 items-center justify-center rounded-md border border-emerald bg-emerald px-6 text-body font-semibold text-white enabled:hover:border-emerald-dark enabled:hover:bg-emerald-dark disabled:cursor-not-allowed disabled:border-border disabled:bg-border disabled:text-ink-muted ${focusRing}`}
            >
                <span className={form.processing ? 'opacity-0' : undefined}>{estimatorText.button}</span>
                {form.processing && <LoaderCircle aria-hidden="true" className="absolute size-5 animate-spin" />}
            </button>

            <div aria-live="polite">
                {failed && <p className="mt-6 text-body text-danger">{estimatorText.failed}</p>}

                {estimate !== null && (
                    <div className="mt-8 border-t border-border pt-6">
                        <p className="inline-flex rounded-sm bg-sky-tint px-2 py-1 text-caption text-ink">
                            {estimatorText.indicative}
                        </p>
                        <dl className="mt-4 divide-y divide-border">
                            <Row label={chargeLabels.amount} value={estimate.amount} />
                            <Row label={chargeLabels.serviceFee} value={estimate.serviceFee} />
                            <Row label={chargeLabels.youReceive} value={estimate.youReceive} />
                            <Row label={chargeLabels.interest} value={estimate.interest} />
                            <Row label={estimatorText.dateLabel} value={estimate.repaymentDate} />
                            <Row label={chargeLabels.totalToRepay} value={estimate.totalToRepay} emphasis />
                        </dl>
                    </div>
                )}
            </div>
        </form>
    );
}
