import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { PageSection } from '@/components/page-section';
import { repayText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';
import type { AdvanceSummary } from '@/types/advance';

type Choice = {
    type: 'full' | 'part' | 'interest_only';
    tenure: 'keep_tenure' | 'shorten_tenure' | null;
    amount: string;
    charges: string;
    penalties: string | null;
    principal: string | null;
    fee: string | null;
    left: string | null;
    nextDate: string | null;
    nextAmount: string | null;
    instalments: { dueDate: string; amount: string }[];
};

type Props = {
    advance: AdvanceSummary;
    today: string;
    full: Choice | null;
    waitingForEmployer: boolean;
    interestOnly: Choice | null;
    request: {
        type: Choice['type'];
        tenure: Choice['tenure'];
        amount: string | null;
        requestedOn: string | null;
    } | null;
    preview: Choice[] | null;
};

const panel = 'space-y-4 rounded-lg border border-border bg-white p-4 md:p-6';

function Panel({ id, heading, children }: { id: string; heading: string; children: ReactNode }) {
    return (
        <section aria-labelledby={id} className={panel}>
            <h2 id={id} className="text-card-heading text-ink">
                {heading}
            </h2>
            {children}
        </section>
    );
}

function Figures({ choice }: { choice: Choice }) {
    return (
        <>
            <FigureList
                rows={[
                    [repayText.charges, choice.charges],
                    [repayText.penalties, choice.penalties],
                    [repayText.principal, choice.principal],
                    [repayText.fee, choice.fee],
                    [choice.type === 'full' ? repayText.fullTotal : repayText.total, choice.amount],
                    [repayText.left, choice.left],
                    [repayText.nextDate, choice.nextDate],
                    [repayText.nextAmount, choice.nextAmount],
                ]}
            />
            {choice.instalments.length > 0 && (
                <ul className="divide-y divide-border">
                    {choice.instalments.map((row) => (
                        <li key={row.dueDate} className="flex flex-wrap items-baseline justify-between gap-x-4 py-2">
                            <span className="text-body text-ink tabular-nums">{row.dueDate}</span>
                            <span className="text-body font-semibold text-ink tabular-nums">{row.amount}</span>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

// Confirms one choice. The amount is worked out again on the server.
function ChooseButton({
    advanceId,
    choice,
    label,
    amount = '',
}: {
    advanceId: number;
    choice: Choice;
    label: string;
    amount?: string;
}) {
    const form = useForm({});
    const { ask, dialog } = useConfirm();

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                ask({ action: repayText.confirm, button: label }, () => {
                    form.transform(() => ({ type: choice.type, amount, tenure: choice.tenure }));
                    form.post(route('borrower.advances.repay.store', advanceId), { preserveScroll: true });
                });
            }}
        >
            <SubmitButton processing={form.processing}>{label}</SubmitButton>
            {dialog}
        </form>
    );
}

function partLabel(choice: Choice) {
    if (choice.tenure === null) return repayText.choosePart;

    return choice.tenure === 'keep_tenure' ? repayText.chooseKeep : repayText.chooseShorten;
}

// Part of the advance: the borrower types an amount, sees what it does, then confirms.
function RepayPart({ advance, preview }: { advance: AdvanceSummary; preview: Choice[] | null }) {
    const form = useForm({ type: 'part', amount: '' });

    return (
        <Panel id="part-heading" heading={repayText.partHeading}>
            <p className="text-body text-ink">
                {advance.payroll ? repayText.partIntroPayroll : repayText.partIntroDirect}
            </p>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('borrower.advances.repay.preview', advance.id), { preserveScroll: true });
                }}
                noValidate
                className="max-w-sm space-y-4"
            >
                <TextField
                    id="repay-amount"
                    name="amount"
                    label={repayText.amountLabel}
                    unit="ZMW"
                    inputMode="decimal"
                    maxLength={12}
                    value={form.data.amount}
                    onChange={(value) => {
                        form.setData('amount', value);
                    }}
                    error={form.errors.amount}
                />
                <SubmitButton processing={form.processing} variant="secondary">
                    {repayText.show}
                </SubmitButton>
            </form>
            {preview !== null && (
                <div role="status" className={preview.length > 1 ? 'grid gap-6 md:grid-cols-2' : ''}>
                    {preview.map((choice) => (
                        <div key={choice.tenure ?? 'part'} className="space-y-4 border-t border-border pt-4">
                            {choice.tenure !== null && (
                                <h3 className="text-body font-semibold text-ink">
                                    {choice.tenure === 'keep_tenure' ? repayText.keep : repayText.shorten}
                                </h3>
                            )}
                            <Figures choice={choice} />
                            <ChooseButton
                                advanceId={advance.id}
                                choice={choice}
                                label={partLabel(choice)}
                                // The previewed amount, not what is typed since. "ZMW 1,250.50" to "1250.50".
                                amount={choice.amount.replace(/[^\d.]/g, '')}
                            />
                        </div>
                    ))}
                </div>
            )}
        </Panel>
    );
}

// "Repay loan" (PHASES.md P2-X2, SYSTEM_DESIGN.md sections 5.6, 5.9 and 5.10): exact amounts
// first, then one choice. Nothing changes until Dynamik records the money.
export default function Repay({ advance, today, full, waitingForEmployer, interestOnly, request, preview }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    return (
        <BorrowerLayout title={repayText.heading}>
            <PageSection tone="surface" compact>
                <div className="mx-auto max-w-3xl space-y-6">
                    <Link
                        href={route('borrower.advances.show', advance.id)}
                        className="inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald"
                    >
                        <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                        {repayText.back}
                    </Link>
                    <div className="space-y-2">
                        <h1 className="text-page-title text-ink">{repayText.heading}</h1>
                        <p className="text-body text-ink">{repayText.intro}</p>
                        <p className="text-body text-ink-muted">{`${repayText.today} ${today}.`}</p>
                    </div>
                    <StatusMessage />
                    {errors.repayment !== undefined && (
                        <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                            {errors.repayment}
                        </p>
                    )}

                    {request !== null && (
                        <Panel id="request-heading" heading={repayText.requestHeading}>
                            <p className="text-body font-semibold text-ink">
                                {repayText.requested[request.tenure ?? request.type]}
                            </p>
                            <FigureList
                                rows={[
                                    [repayText.total, request.amount],
                                    [repayText.requestedOn, request.requestedOn],
                                ]}
                            />
                            <p className="text-body text-ink">{repayText.howToPay}</p>
                        </Panel>
                    )}

                    {full === null ? (
                        <p className={`${panel} text-body text-ink`}>
                            {waitingForEmployer ? repayText.waitingForEmployer : repayText.closed}
                        </p>
                    ) : (
                        <>
                            <Panel id="full-heading" heading={repayText.fullHeading}>
                                <p className="text-body text-ink">{repayText.fullIntro}</p>
                                <Figures choice={full} />
                                <ChooseButton advanceId={advance.id} choice={full} label={repayText.chooseFull} />
                            </Panel>
                            <RepayPart advance={advance} preview={preview} />
                        </>
                    )}

                    {interestOnly !== null && (
                        <Panel id="interest-heading" heading={repayText.interestHeading}>
                            <p className="text-body text-ink">{repayText.interestIntro}</p>
                            <Figures choice={interestOnly} />
                            <ChooseButton
                                advanceId={advance.id}
                                choice={interestOnly}
                                label={repayText.chooseInterest}
                            />
                        </Panel>
                    )}
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
