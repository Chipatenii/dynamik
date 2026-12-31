import { Link, useForm, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
import { ButtonLink } from '@/components/button-link';
import { FigureList } from '@/components/figure-list';
import { ReasonForm } from '@/components/admin/reason-form';
import { useConfirm } from '@/components/confirm-dialog';
import { PageHeading } from '@/components/page-heading';
import { StatusMessage } from '@/components/form/status-message';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { adminConfirmText, payoutsText } from '@/content/admin';
import AdminLayout from '@/layouts/admin-layout';
import type { PayoutAccountState } from '@/types/advance';

type Account = {
    id: number;
    provider: 'mtn' | 'airtel' | 'zamtel';
    number: string;
    registeredName: string | null;
    state: PayoutAccountState;
};

type Props = {
    today: string;
    payouts: {
        advanceId: number;
        name: string;
        employer: string;
        amount: string | null;
        requestedAt: string;
        account: Account;
        approvedByYou: boolean;
        stopped: boolean;
    }[];
};

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';

// Recording one manual payout: the provider's reference and the day the money was sent.
// A recorded payout cannot be taken back, so it asks first once a reference is given
// (PHASES.md P1-R2). Without one the server's message asks for it.
type Payout = Props['payouts'][number];

function RecordPayout({ payout, today }: { payout: Payout; today: string }) {
    const { name, advanceId, account, amount } = payout;
    const [unknown, setUnknown] = useState(false);
    const unresolved = () => {
        setUnknown(true);
        return false;
    };
    const id = useId();
    const form = useForm({ reference: '', paid_on: today });
    const { ask, dialog } = useConfirm();

    if (unknown)
        return (
            <div className="space-y-3">
                <p role="alert" className="text-warning">
                    {payoutsText.unconfirmed}
                </p>
                <ButtonLink href={route('admin.payouts.index')}>{payoutsText.refresh}</ButtonLink>
            </div>
        );

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const save = () => {
                    form.post(route('admin.payouts.confirm', advanceId), {
                        preserveScroll: true,
                        onNetworkError: unresolved,
                        onHttpException: unresolved,
                    });
                };

                if (form.data.reference.trim() === '') save();
                else
                    ask(
                        {
                            heading: payoutsText.recorded,
                            action: adminConfirmText.recordPayout,
                            name,
                            final: true,
                            button: payoutsText.record,
                            details: (
                                <FigureList
                                    rows={[
                                        [payoutsText.amount, amount],
                                        [
                                            payoutsText.sendTo,
                                            [payoutsText.provider[account.provider], account.number].join(' '),
                                        ],
                                        [payoutsText.referenceLabel, form.data.reference],
                                        [payoutsText.paidOnLabel, form.data.paid_on],
                                    ]}
                                />
                            ),
                        },
                        save,
                    );
            }}
            noValidate
            className="grid gap-4 sm:grid-cols-2"
        >
            <TextField
                id={`${id}-reference`}
                name="reference"
                label={payoutsText.referenceLabel}
                value={form.data.reference}
                onChange={(value) => {
                    form.setData('reference', value);
                }}
                error={form.errors.reference}
                maxLength={64}
            />
            <TextField
                id={`${id}-paid-on`}
                name="paid_on"
                type="date"
                label={payoutsText.paidOnLabel}
                value={form.data.paid_on}
                onChange={(value) => {
                    form.setData('paid_on', value);
                }}
                error={form.errors.paid_on}
            />
            <div className="sm:col-span-2">
                <SubmitButton processing={form.processing}>{payoutsText.record}</SubmitButton>
            </div>
            {dialog}
        </form>
    );
}

// Before sending: a name that does not match stops the payout (Innocent, 31 December 2026).
function CheckName({ account, name }: { account: Account; name: string }) {
    const { ask, dialog } = useConfirm();
    const id = useId();
    const form = useForm({ registered_name: '' });

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                const save = () => {
                    form.post(route('admin.payout-accounts.verify', account.id), { preserveScroll: true });
                };
                if (!form.data.registered_name.trim()) {
                    save();
                    return;
                }
                ask(
                    {
                        heading: payoutsText.checkName,
                        action: payoutsText.checkAction,
                        name,
                        button: payoutsText.saveName,
                        details: (
                            <>
                                <FigureList
                                    rows={[
                                        [payoutsText.sendTo, account.number],
                                        [payoutsText.registeredNameLabel, form.data.registered_name],
                                    ]}
                                />
                                <p className="text-warning">{payoutsText.consequence}</p>
                            </>
                        ),
                    },
                    save,
                );
            }}
            noValidate
            className="flex flex-col gap-3 sm:flex-row sm:items-end"
        >
            <div className="min-w-0 flex-1">
                <TextField
                    id={`${id}-name`}
                    name="registered_name"
                    label={payoutsText.registeredNameLabel}
                    value={form.data.registered_name}
                    onChange={(value) => {
                        form.setData('registered_name', value);
                    }}
                    error={form.errors.registered_name}
                    maxLength={255}
                />
            </div>
            <SubmitButton processing={form.processing}>{payoutsText.saveName}</SubmitButton>
            {dialog}
        </form>
    );
}

// The accounts queue (SYSTEM_DESIGN.md section 6.5, PHASES.md P1-C6).
export default function Payouts({ today, payouts }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string | undefined> };

    return (
        <AdminLayout title={payoutsText.heading}>
            <div className="space-y-6">
                <PageHeading title={payoutsText.heading} intro={payoutsText.intro} />
                <StatusMessage />

                <section aria-labelledby="queue-heading" className="space-y-4">
                    <h2 id="queue-heading" className="text-section-heading text-ink">
                        {payoutsText.queueHeading} ({payouts.length})
                    </h2>
                    {payouts.length === 0 ? (
                        <p className={`${panel} text-body text-ink`}>{payoutsText.queueEmpty}</p>
                    ) : (
                        <ul className="space-y-4">
                            {payouts.map((payout) => (
                                <li key={payout.advanceId} className={`${panel} space-y-4`}>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h3 className="text-card-heading wrap-anywhere text-ink">{payout.name}</h3>
                                            <p className="text-caption text-ink-muted">{payout.employer}</p>
                                        </div>
                                        <Link
                                            href={route('admin.advances.show', payout.advanceId)}
                                            className="inline-flex min-h-11 items-center text-body text-emerald-dark underline underline-offset-4 hover:text-ink"
                                        >
                                            {payoutsText.openAdvance}
                                        </Link>
                                    </div>
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="text-section-heading text-ink tabular-nums">{payout.amount}</p>
                                        <p className="text-caption text-ink-muted">{payout.requestedAt}</p>
                                    </div>
                                    <details className="group">
                                        <summary className="action-button flex min-h-12 cursor-pointer items-center justify-between gap-3 rounded-md bg-emerald-dark px-4 text-body font-semibold text-white hover:bg-ink">
                                            {payout.stopped ||
                                            payout.approvedByYou ||
                                            payout.account.state === 'different'
                                                ? payoutsText.blocked
                                                : payout.account.state === 'waiting'
                                                  ? payoutsText.checkName
                                                  : payoutsText.review}
                                            <ChevronDown
                                                aria-hidden="true"
                                                className="size-5 shrink-0 group-open:rotate-180 motion-safe:transition-transform"
                                            />
                                        </summary>
                                        <div className="settle mt-4 space-y-4">
                                            <dl className="grid gap-4 rounded-md bg-sky-tint p-4 sm:grid-cols-3">
                                                <div>
                                                    <dt className="text-caption text-ink-muted">
                                                        {payoutsText.amount}
                                                    </dt>
                                                    <dd className="text-amount text-ink tabular-nums">
                                                        {payout.amount}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-caption text-ink-muted">
                                                        {payoutsText.sendTo}
                                                    </dt>
                                                    <dd className="text-body text-ink tabular-nums">
                                                        {`${payoutsText.provider[payout.account.provider]} ${payout.account.number}`}
                                                    </dd>
                                                    <dd className="text-caption text-ink-muted">
                                                        {payout.account.registeredName}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-caption text-ink-muted">
                                                        {payoutsText.requested}
                                                    </dt>
                                                    <dd className="text-body text-ink tabular-nums">
                                                        {payout.requestedAt}
                                                    </dd>
                                                </div>
                                            </dl>
                                            {errors[`payout.${String(payout.advanceId)}`] !== undefined && (
                                                <p role="alert" className="text-body text-danger">
                                                    {errors[`payout.${String(payout.advanceId)}`]}
                                                </p>
                                            )}
                                            {errors[`account.${String(payout.account.id)}`] !== undefined && (
                                                <p role="alert" className="text-body text-danger">
                                                    {errors[`account.${String(payout.account.id)}`]}
                                                </p>
                                            )}
                                            {payout.stopped && (
                                                <p role="alert" className="text-body text-danger">
                                                    {payoutsText.stopped}
                                                </p>
                                            )}
                                            {payout.approvedByYou ? (
                                                <p className="text-body text-ink">{payoutsText.approvedByYou}</p>
                                            ) : (
                                                <div className="space-y-4">
                                                    {payout.account.state === 'matches' &&
                                                        (payout.stopped ? (
                                                            <details>
                                                                <summary className="cursor-pointer py-3 font-semibold text-emerald-dark">
                                                                    {payoutsText.historical}
                                                                </summary>
                                                                <p className="mb-3 text-warning">
                                                                    {payoutsText.verifyReceipt}
                                                                </p>
                                                                <RecordPayout payout={payout} today={today} />
                                                            </details>
                                                        ) : (
                                                            <RecordPayout payout={payout} today={today} />
                                                        ))}
                                                    {payout.account.state === 'waiting' && (
                                                        <>
                                                            <p className="text-body text-ink">
                                                                {payoutsText.checkNameFirst}
                                                            </p>
                                                            <CheckName name={payout.name} account={payout.account} />
                                                        </>
                                                    )}
                                                    {payout.account.state === 'different' && (
                                                        <p role="alert" className="text-body text-danger">
                                                            {payoutsText.nameDifferent}
                                                        </p>
                                                    )}
                                                    <ReasonForm
                                                        label={payoutsText.markFailed}
                                                        fieldLabel={payoutsText.failReasonLabel}
                                                        cancelLabel={payoutsText.cancel}
                                                        action={route('admin.payouts.fail', payout.advanceId)}
                                                        confirmation={{
                                                            action: adminConfirmText.markPayoutFailed,
                                                            name: payout.name,
                                                        }}
                                                    />
                                                </div>
                                            )}
                                        </div>
                                    </details>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AdminLayout>
    );
}
