import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { useId } from 'react';
import { ButtonLink } from '@/components/button-link';
import { useConfirm } from '@/components/confirm-dialog';
import { FigureList } from '@/components/figure-list';
import { StatusMessage } from '@/components/form/status-message';
import { FormActions } from '@/components/form/form-actions';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { PageSection } from '@/components/page-section';
import { StatusBadge } from '@/components/status-badge';
import { advanceText, offerConfirmText, payoutAccountText, repayText, verifyText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';
import { useCodeWait } from '@/lib/use-code-wait';
import {
    type AdvanceFigures,
    type AdvanceSummary,
    advanceStatusTone,
    type InstalmentRow,
    type PayoutAccountState,
} from '@/types/advance';

type Props = {
    advance: AdvanceSummary & { reason: string | null };
    offer: AdvanceFigures | null;
    figures: AdvanceFigures | null;
    instalments: InstalmentRow[];
    repaid: { amount: string; date: string | null } | null;
    payoutAccount: { provider: string; ending: string; state: PayoutAccountState } | null;
    statement: boolean;
    closureLetter: boolean;
    codeSent: boolean;
    localCode: string | null;
};

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';
const textLink =
    'inline-flex min-h-11 items-center gap-2 text-body text-emerald-dark underline underline-offset-4 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald';

function term(figures: AdvanceFigures | AdvanceSummary) {
    if (figures.months !== null) {
        return `${String(figures.months)} ${figures.months === 1 ? advanceText.month : advanceText.months}`;
    }

    return null;
}

// The charges summary in CONTENT.md section 11, for the offer or the paid advance.
function Summary({ figures }: { figures: AdvanceFigures }) {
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
            ]}
        />
    );
}

// Once repaid, what was paid instead of the first figures, which an early repayment changes.
function RepaidSummary({ figures, repaid }: { figures: AdvanceFigures; repaid: NonNullable<Props['repaid']> }) {
    return (
        <FigureList
            rows={[
                [advanceText.amount, figures.amount],
                [advanceText.applicationFee, figures.applicationFee],
                [advanceText.youReceive, figures.youReceive],
                [advanceText.totalRepaid, repaid.amount],
                [advanceText.repaidOn, repaid.date],
            ]}
        />
    );
}

// Accepting the offer with an SMS code (SYSTEM_DESIGN.md section 6.4).
function AcceptOffer({
    advanceId,
    codeSent,
    localCode,
}: {
    advanceId: number;
    codeSent: boolean;
    localCode: string | null;
}) {
    const id = useId();
    const { errors } = usePage().props;
    const { waiting, live } = useCodeWait();
    const codeError = live(errors.code);
    const send = useForm({});
    const accept = useForm({ code: '' });
    const reject = useForm({});
    const { ask, dialog } = useConfirm();

    return (
        <div className="space-y-4">
            <p className="text-body text-ink">{advanceText.acceptIntro}</p>
            {codeSent && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        accept.post(route('borrower.advances.offer.accept', advanceId), { preserveScroll: true });
                    }}
                    noValidate
                    className="max-w-sm space-y-4"
                >
                    {localCode !== null && (
                        <p className="rounded-md border border-border bg-surface p-3 text-body text-ink">
                            {`${verifyText.localNotice} ${localCode}`}
                        </p>
                    )}
                    <TextField
                        id={`${id}-code`}
                        name="code"
                        label={advanceText.codeLabel}
                        value={accept.data.code}
                        onChange={(value) => {
                            accept.setData('code', value);
                        }}
                        // From both the check and asking for a new code.
                        error={errors.code}
                        autoComplete="one-time-code"
                        inputMode="numeric"
                        maxLength={6}
                    />
                    <SubmitButton processing={accept.processing}>{advanceText.accept}</SubmitButton>
                </form>
            )}
            {!codeSent && codeError !== undefined && (
                <p className="text-body text-danger">
                    {/* Read out once, not again at every second of a countdown. */}
                    <span role="alert" className="sr-only">
                        {errors.code}
                    </span>
                    <span aria-hidden="true">{codeError}</span>
                </p>
            )}
            <FormActions>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        send.post(route('borrower.advances.offer.code', advanceId), { preserveScroll: true });
                    }}
                >
                    <SubmitButton
                        processing={send.processing}
                        disabled={waiting}
                        variant={codeSent ? 'secondary' : 'primary'}
                    >
                        {codeSent ? advanceText.sendNewCode : advanceText.sendCode}
                    </SubmitButton>
                </form>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        // Rejecting ends the offer for good (PHASES.md P1-R2).
                        ask(
                            {
                                action: offerConfirmText.reject,
                                final: true,
                                button: advanceText.reject,
                                variant: 'danger',
                            },
                            () => {
                                reject.post(route('borrower.advances.offer.reject', advanceId), {
                                    preserveScroll: true,
                                });
                            },
                        );
                    }}
                >
                    <SubmitButton processing={reject.processing} variant="danger">
                        {advanceText.reject}
                    </SubmitButton>
                </form>
            </FormActions>
            {dialog}
        </div>
    );
}

// "Get paid" (SYSTEM_DESIGN.md section 6.5). Accounts check a new number before
// they send the money, so only a missing number or one in another name stops the borrower.
function GetPaid({
    advanceId,
    account,
    failed,
}: {
    advanceId: number;
    account: Props['payoutAccount'];
    failed: boolean;
}) {
    const form = useForm({});
    const ready = account !== null && account.state !== 'different';

    return (
        <section aria-labelledby="get-paid-heading" className={`${panel} space-y-4`}>
            <h2 id="get-paid-heading" className="text-card-heading text-ink">
                {advanceText.getPaidHeading}
            </h2>
            {failed && ready && (
                <p role="alert" className="text-body text-danger">
                    {advanceText.payoutFailed}
                </p>
            )}
            {ready ? (
                <>
                    <p className="text-body text-ink">{`${advanceText.getPaidIntro} ${advanceText.numberEnding} ${account.ending}.`}</p>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(route('borrower.advances.payout', advanceId), { preserveScroll: true });
                        }}
                    >
                        <SubmitButton processing={form.processing}>{advanceText.getPaid}</SubmitButton>
                    </form>
                </>
            ) : (
                <>
                    <p className="text-body text-ink">
                        {account === null ? advanceText.payoutAccountNeeded : payoutAccountText.differentHelp}
                    </p>
                    <ButtonLink href={route('borrower.payout-account.edit')}>{advanceText.addNumber}</ButtonLink>
                </>
            )}
        </section>
    );
}

// A plain link, as the browser saves the PDF and the page stays as it is.
function DownloadLink({ href, children }: { href: string; children: string }) {
    return (
        <a href={href} download className={textLink}>
            <Download aria-hidden="true" className="size-4 shrink-0" />
            {children}
        </a>
    );
}

// One advance for the borrower (PHASES.md P1-C6). Applying comes with Phase 2.
export default function Advance(props: Props) {
    const { advance, offer, figures, instalments, payoutAccount, codeSent, localCode } = props;
    const { errors } = usePage().props;
    const status = advance.status;

    return (
        <BorrowerLayout title={advanceText.heading}>
            <PageSection tone="surface" compact>
                <div className="mx-auto max-w-3xl space-y-6">
                    <Link href={route('borrower.dashboard')} className={textLink}>
                        <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
                        {advanceText.back}
                    </Link>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h1 className="text-page-title text-ink">{advanceText.heading}</h1>
                        <StatusBadge tone={advanceStatusTone[status]}>{advanceText.status[status]}</StatusBadge>
                    </div>
                    <StatusMessage />
                    {(errors.offer ?? errors.payout) !== undefined && (
                        <p role="alert" className="rounded-md border border-danger bg-white p-4 text-body text-danger">
                            {errors.offer ?? errors.payout}
                        </p>
                    )}

                    {status === 'offered' && offer !== null && (
                        <section aria-labelledby="offer-heading" className={`${panel} space-y-4`}>
                            <h2 id="offer-heading" className="text-card-heading text-ink">
                                {advanceText.offerHeading}
                            </h2>
                            {term(offer) !== null && <p className="text-body text-ink">{term(offer)}</p>}
                            <Summary figures={offer} />
                            <p className="text-body text-ink">{advanceText.offerNote}</p>
                            <p className="text-body text-ink">
                                <span className="font-semibold">{advanceText.expires}</span> {offer.expiresAt}
                            </p>
                            <AcceptOffer advanceId={advance.id} codeSent={codeSent} localCode={localCode} />
                        </section>
                    )}

                    {(status === 'accepted' || status === 'payout_failed') && (
                        <>
                            {offer !== null && (
                                <section aria-labelledby="offer-heading" className={`${panel} space-y-4`}>
                                    <h2 id="offer-heading" className="text-card-heading text-ink">
                                        {advanceText.offerHeading}
                                    </h2>
                                    <Summary figures={offer} />
                                    <p className="text-body text-ink">{advanceText.offerNote}</p>
                                </section>
                            )}
                            <GetPaid
                                advanceId={advance.id}
                                account={payoutAccount}
                                failed={status === 'payout_failed'}
                            />
                        </>
                    )}

                    {status === 'paying_out' && (
                        <p className={`${panel} text-body text-ink`}>{advanceText.payingOut}</p>
                    )}

                    {status === 'declined' && (
                        <section className={`${panel} space-y-2`}>
                            <p className="text-body text-ink">{advanceText.declined}</p>
                            {advance.reason !== null && (
                                <p className="text-body text-ink">
                                    <span className="font-semibold">{advanceText.reason}</span> {advance.reason}
                                </p>
                            )}
                        </section>
                    )}

                    {figures !== null && (
                        <>
                            <section aria-labelledby="paid-heading" className={`${panel} space-y-4`}>
                                <h2 id="paid-heading" className="text-card-heading text-ink">
                                    {advanceText.paidHeading}
                                </h2>
                                <p className="text-body text-ink">
                                    <span className="font-semibold">{advanceText.paidOn}</span> {figures.payoutDate}
                                </p>
                                {props.repaid === null ? (
                                    <Summary figures={figures} />
                                ) : (
                                    <RepaidSummary figures={figures} repaid={props.repaid} />
                                )}
                                {(status === 'active' || status === 'overdue') && (
                                    <ButtonLink href={route('borrower.advances.repay', advance.id)}>
                                        {repayText.button}
                                    </ButtonLink>
                                )}
                            </section>
                            {instalments.length > 0 && (
                                <ul aria-labelledby="paid-heading" className={`${panel} divide-y divide-border py-2`}>
                                    {instalments.map((row) => (
                                        <li
                                            key={row.number}
                                            className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3"
                                        >
                                            <div>
                                                <p className="text-body text-ink tabular-nums">{row.dueDate}</p>
                                                <p className="text-caption text-ink-muted">{`${advanceText.repaymentColumn} ${String(row.number)}`}</p>
                                            </div>
                                            <p className="text-body font-semibold whitespace-nowrap text-ink tabular-nums">
                                                {row.amount}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </>
                    )}

                    {props.statement && (
                        <section aria-labelledby="documents-heading" className={`${panel} space-y-2`}>
                            <h2 id="documents-heading" className="text-card-heading text-ink">
                                {advanceText.documentsHeading}
                            </h2>
                            <div className="flex flex-wrap gap-x-6">
                                <DownloadLink href={route('borrower.advances.statement', advance.id)}>
                                    {advanceText.statement}
                                </DownloadLink>
                                {props.closureLetter && (
                                    <DownloadLink href={route('borrower.advances.closure-letter', advance.id)}>
                                        {advanceText.closureLetter}
                                    </DownloadLink>
                                )}
                            </div>
                        </section>
                    )}
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
