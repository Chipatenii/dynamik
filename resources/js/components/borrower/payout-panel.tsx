import { Link, useForm } from '@inertiajs/react';
import { Check, Smartphone } from 'lucide-react';
import { useId, useState } from 'react';
import { ButtonLink } from '@/components/button-link';
import { useConfirm } from '@/components/confirm-dialog';
import { FigureList } from '@/components/figure-list';
import { SubmitButton } from '@/components/form/submit-button';
import { advanceText, payoutAccountText, payoutText } from '@/content/borrower';
import type { AdvanceFigures, PayoutAccountState } from '@/types/advance';

export type PayoutAccount = {
    provider: keyof typeof payoutAccountText.provider;
    ending: string;
    state: PayoutAccountState;
} | null;
export type Payout = { id: number; status: 'accepted' | 'payout_failed' | 'paying_out'; offer: AdvanceFigures | null };

export function PayoutSteps({ step }: { step: 1 | 2 | 3 }) {
    return (
        <ol className="grid grid-cols-3 gap-2 text-caption">
            {[payoutText.accepted, payoutText.pending, payoutText.paid].map((label, index) => (
                <li
                    key={label}
                    aria-current={step === index + 1 ? 'step' : undefined}
                    className={index < step ? 'font-semibold text-emerald-dark' : 'text-ink-muted'}
                >
                    <div className="mb-2 h-1 overflow-hidden rounded-sm bg-border">
                        {index < step && <div className="step-fill h-full bg-emerald" />}
                    </div>
                    {index < step && <Check aria-hidden="true" className="mr-1 inline size-4" />}
                    {label}
                </li>
            ))}
        </ol>
    );
}

export function OfferSummary({ figures }: { figures: AdvanceFigures }) {
    return (
        <FigureList
            rows={[
                [advanceText.amount, figures.amount],
                [advanceText.applicationFee, figures.applicationFee],
                [advanceText.youReceive, figures.youReceive],
                [advanceText.charges, figures.charges],
                [advanceText.monthlyRepayment, figures.payroll ? figures.monthlyRepayment : null],
                [advanceText.totalRepayment, figures.totalRepayment],
                [
                    figures.payroll ? advanceText.firstRepaymentDate : advanceText.repaymentDate,
                    figures.firstRepaymentDate,
                ],
                [
                    payoutText.finalDate,
                    figures.finalRepaymentDate === figures.firstRepaymentDate ? null : figures.finalRepaymentDate,
                ],
            ]}
        />
    );
}

type Props = Payout & { account: PayoutAccount; canBorrow: boolean; canChange: boolean; onDashboard?: boolean };

export function PayoutPanel({ id, status, offer, account, canBorrow, canChange, onDashboard = false }: Props) {
    const title = useId();
    const form = useForm({});
    const { ask, dialog } = useConfirm();
    const [unknown, setUnknown] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const pending = status === 'paying_out';
    const change = route('borrower.payout-account.edit', { advance: id });
    const detail = route('borrower.advances.show', id);
    const destination =
        account === null
            ? null
            : `${payoutAccountText.provider[account.provider]}, ${advanceText.numberEnding} ${account.ending}`;
    const ready = account !== null && account.state !== 'different';
    const unresolved = () => {
        setUnknown(true);
        return false;
    };

    return (
        <section
            id={'payout-' + String(id)}
            aria-labelledby={title}
            className="scroll-mt-4 overflow-hidden rounded-lg border border-border bg-white"
        >
            <div className="flex flex-wrap items-center justify-between gap-3 bg-emerald-tint p-4 md:px-6">
                <div>
                    <h2 id={title} className="text-body font-semibold text-emerald-dark">
                        {advanceText.youReceive}
                    </h2>
                    <p className="text-amount text-ink">{offer?.youReceive}</p>
                </div>
                {destination && (
                    <p className="flex items-center gap-2 text-body text-ink">
                        <Smartphone aria-hidden="true" className="size-5 shrink-0 text-emerald-dark" />
                        {destination}
                    </p>
                )}
            </div>
            <div className="space-y-4 p-4 text-body text-ink md:p-6">
                <PayoutSteps step={pending ? 2 : 1} />
                {!canChange && !pending && canBorrow && (
                    <p className="text-caption text-ink-muted">{payoutText.locked}</p>
                )}
                {pending ? (
                    <p role="status" className="settle rounded-md bg-sky-tint p-4">
                        {advanceText.payingOut}
                    </p>
                ) : unknown ? (
                    <div className="space-y-3">
                        <p role="alert">{payoutText.unknown}</p>
                        <ButtonLink href={detail}>{payoutText.check}</ButtonLink>
                    </div>
                ) : !canBorrow ? (
                    <p>{payoutText.blocked}</p>
                ) : !ready ? (
                    <div className="space-y-3">
                        <p>{account === null ? advanceText.payoutAccountNeeded : payoutAccountText.differentHelp}</p>
                        {canChange && <ButtonLink href={change}>{advanceText.addNumber}</ButtonLink>}
                    </div>
                ) : (
                    offer !== null && (
                        <>
                            {status === 'payout_failed' && (
                                <p role="alert" className="text-danger">
                                    {advanceText.payoutFailed}
                                </p>
                            )}
                            <div className="flex flex-wrap justify-between gap-x-8 gap-y-2">
                                <p>
                                    {advanceText.totalRepayment}{' '}
                                    <strong className="block tabular-nums">{offer.totalRepayment}</strong>
                                </p>
                                <p>
                                    {offer.payroll ? advanceText.firstRepaymentDate : advanceText.repaymentDate}{' '}
                                    <strong className="block">{offer.firstRepaymentDate}</strong>
                                </p>
                            </div>
                            {account.state === 'waiting' && (
                                <p className="text-caption text-ink-muted">{payoutText.waiting}</p>
                            )}
                            {error !== null && (
                                <p role="alert" className="text-danger">
                                    {error}
                                </p>
                            )}
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    if (form.processing) return;
                                    ask(
                                        {
                                            heading: payoutText.confirm,
                                            action: payoutText.action,
                                            details: (
                                                <>
                                                    <p className="rounded-md bg-emerald-tint p-3 font-semibold">
                                                        {payoutText.destination} {destination}
                                                    </p>
                                                    <OfferSummary figures={offer} />
                                                    <p className="text-caption">{advanceText.offerNote}</p>
                                                </>
                                            ),
                                            button: payoutText.request,
                                        },
                                        () => {
                                            setError(null);
                                            form.post(route('borrower.advances.payout', id), {
                                                onNetworkError: unresolved,
                                                onHttpException: unresolved,
                                                onCancel: unresolved,
                                                onError: (errors) => {
                                                    setError(Object.values(errors)[0] ?? payoutText.unknown);
                                                },
                                            });
                                        },
                                    );
                                }}
                            >
                                <SubmitButton fullWidth processing={form.processing}>
                                    {advanceText.getPaid}
                                </SubmitButton>
                            </form>
                        </>
                    )
                )}
                <div className="flex flex-wrap items-start justify-between gap-x-4">
                    {onDashboard ? (
                        <Link
                            className="inline-flex min-h-11 items-center font-semibold text-emerald-dark underline underline-offset-4"
                            href={detail}
                        >
                            {advanceText.open}
                        </Link>
                    ) : (
                        offer && (
                            <details className="grow basis-1/2">
                                <summary className="cursor-pointer py-3 font-semibold text-emerald-dark">
                                    {payoutText.breakdown}
                                </summary>
                                <OfferSummary figures={offer} />
                                <p className="text-caption">{advanceText.offerNote}</p>
                            </details>
                        )
                    )}
                    {ready && canBorrow && canChange && !pending && !unknown && !form.processing && (
                        <Link
                            className="inline-flex min-h-11 items-center text-emerald-dark underline underline-offset-4"
                            href={change}
                        >
                            {payoutAccountText.changeHeading}
                        </Link>
                    )}
                </div>
                {dialog}
            </div>
        </section>
    );
}
