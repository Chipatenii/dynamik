import { useForm } from '@inertiajs/react';
import { ButtonLink } from '@/components/button-link';
import { StatusMessage } from '@/components/form/status-message';
import { PageHeading } from '@/components/page-heading';
import { SelectField } from '@/components/form/select-field';
import { SubmitButton } from '@/components/form/submit-button';
import { TextField } from '@/components/form/text-field';
import { PageSection } from '@/components/page-section';
import { type BadgeTone, StatusBadge } from '@/components/status-badge';
import { advanceText, payoutAccountText, payoutText } from '@/content/borrower';
import BorrowerLayout from '@/layouts/borrower-layout';
import type { PayoutAccountState } from '@/types/advance';

type Provider = 'mtn' | 'airtel' | 'zamtel';

type Props = {
    locked: boolean;
    advance: number | null;
    account: { provider: Provider; ending: string; state: PayoutAccountState } | null;
};

const panel = 'rounded-lg border border-border bg-white p-4 md:p-6';
const stateTone: Record<Exclude<PayoutAccountState, 'waiting'>, BadgeTone> = {
    matches: 'success',
    different: 'danger',
};

// The mobile money number the borrower is paid on (PHASES.md P1-C6). Accounts check it is
// in the borrower's own name before they send the money, so a new number needs nothing more
// from the borrower and shows no badge (Innocent, 31 December 2026).
export default function PayoutAccount({ account, locked, advance }: Props) {
    const form = useForm({ provider: '', number: '', advance });

    return (
        <BorrowerLayout title={payoutAccountText.heading}>
            <PageSection tone="surface" compact>
                <div className="mx-auto max-w-2xl space-y-6">
                    <PageHeading title={payoutAccountText.heading} intro={payoutAccountText.intro} />
                    <StatusMessage />

                    <section aria-labelledby="current-heading" className={`${panel} space-y-3`}>
                        <h2 id="current-heading" className="text-card-heading text-ink">
                            {payoutAccountText.current}
                        </h2>
                        {account === null ? (
                            <p className="text-body text-ink">{payoutAccountText.none}</p>
                        ) : (
                            <>
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <p className="text-body text-ink tabular-nums">
                                        {`${payoutAccountText.provider[account.provider]}, ${advanceText.numberEnding} ${account.ending}`}
                                    </p>
                                    {account.state !== 'waiting' && (
                                        <StatusBadge tone={stateTone[account.state]}>
                                            {payoutAccountText.state[account.state]}
                                        </StatusBadge>
                                    )}
                                </div>
                                {account.state === 'different' && (
                                    <p className="text-body text-ink">{payoutAccountText.differentHelp}</p>
                                )}
                            </>
                        )}
                    </section>

                    {locked ? (
                        <section className={panel}>
                            <p role="status" className="mb-4 text-body text-ink">
                                {payoutText.locked}
                            </p>
                            <ButtonLink href={route('borrower.dashboard')}>{payoutText.check}</ButtonLink>
                        </section>
                    ) : (
                        <section aria-labelledby="form-heading" className={`${panel} space-y-4`}>
                            <h2 id="form-heading" className="text-card-heading text-ink">
                                {account === null ? payoutAccountText.formHeading : payoutAccountText.changeHeading}
                            </h2>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.post(route('borrower.payout-account.store'), {
                                        onSuccess: () => {
                                            form.reset();
                                        },
                                    });
                                }}
                                noValidate
                                className="space-y-4"
                            >
                                <SelectField
                                    id="provider"
                                    name="provider"
                                    label={payoutAccountText.providerLabel}
                                    value={form.data.provider}
                                    options={[
                                        { value: 'mtn', label: payoutAccountText.provider.mtn },
                                        { value: 'airtel', label: payoutAccountText.provider.airtel },
                                        { value: 'zamtel', label: payoutAccountText.provider.zamtel },
                                    ]}
                                    placeholder={payoutAccountText.providerPlaceholder}
                                    onChange={(value) => {
                                        form.setData('provider', value);
                                    }}
                                    error={form.errors.provider}
                                />
                                <TextField
                                    id="number"
                                    name="number"
                                    type="tel"
                                    label={payoutAccountText.numberLabel}
                                    helper={payoutAccountText.numberHelper}
                                    value={form.data.number}
                                    onChange={(value) => {
                                        form.setData('number', value);
                                    }}
                                    error={form.errors.number}
                                    autoComplete="tel-national"
                                    inputMode="tel"
                                    maxLength={20}
                                />
                                <SubmitButton processing={form.processing}>{payoutAccountText.save}</SubmitButton>
                            </form>
                        </section>
                    )}
                </div>
            </PageSection>
        </BorrowerLayout>
    );
}
