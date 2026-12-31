<?php

declare(strict_types=1);

namespace App\Domain\Payouts\Actions;

use App\Domain\Applications\Data\AdvanceFigures;
use App\Domain\Applications\Enums\AdvanceStatus;
use App\Domain\Applications\Exceptions\AdvanceTransitionRefused;
use App\Domain\Applications\Models\Advance;
use App\Domain\Applications\Notifications\AdvanceNotifier;
use App\Domain\Applications\Support\AdvanceQuoter;
use App\Domain\Applications\Support\AdvanceTransitions;
use App\Domain\Collections\Models\Instalment;
use App\Domain\Identity\Enums\StaffPermission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BorrowerStanding;
use App\Domain\Ledger\Enums\LedgerEntryType;
use App\Domain\Ledger\Support\Ledger;
use App\Domain\Offers\Models\Offer;
use App\Domain\Payouts\Enums\PayoutStatus;
use App\Domain\Payouts\Exceptions\PayoutRefused;
use App\Domain\Payouts\Models\Payout;
use App\Support\LusakaTime;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The payout is confirmed: Accounts record the provider reference and the day the money
 * was sent (SYSTEM_DESIGN.md sections 6.4 and 6.5). In one transaction it works out the
 * figures again from the actual payout date with the snapshotted rates, writes the
 * repayment schedule and posts the whole advance to the ledger (Innocent, 8 December 2026):
 * the cash sent, the application fee, the service fee and the interest. The ledger then
 * adds up to the total repayment.
 */
final readonly class DisburseAdvance
{
    public function __construct(private AdvanceQuoter $quoter, private AdvanceNotifier $notifier) {}

    /**
     * @throws AdvanceTransitionRefused
     * @throws AuthorizationException
     * @throws PayoutRefused
     */
    public function handle(Advance $advance, User $accountsUser, string $reference, CarbonImmutable $paidOn): Advance
    {
        if (! $accountsUser->can(StaffPermission::RecordPayouts->value)) {
            throw new AuthorizationException('Only Accounts can record a payout.');
        }

        $paidOn = $paidOn->setTimezone(LusakaTime::TIMEZONE)->startOfDay();

        if ($paidOn->greaterThan(LusakaTime::today())) {
            throw new PayoutRefused('payout_date_future');
        }

        $changed = false;

        $moved = AdvanceTransitions::move($advance, AdvanceStatus::Active, $accountsUser->id, null, function (Advance $locked) use ($accountsUser, $reference, $paidOn, &$changed): void {
            // CLAUDE.md section 5, rule 6: whoever approved it cannot pay it out.
            if ($locked->approved_by === $accountsUser->id) {
                throw new AuthorizationException('The loan officer who approved this advance cannot record its payout.');
            }

            if (! BorrowerStanding::mayHaveBeenPaidOn($locked->borrower_id, $paidOn)) {
                throw new PayoutRefused('payout_borrower_stopped');
            }

            $offer = Offer::query()->where('advance_id', $locked->id)->firstOrFail();

            if ($offer->accepted_at === null || $paidOn->lessThan($offer->accepted_at->setTimezone(LusakaTime::TIMEZONE)->startOfDay())) {
                throw new PayoutRefused('payout_date_before_acceptance');
            }

            $payout = Payout::query()->where('advance_id', $locked->id)->where('status', PayoutStatus::Requested->value)->lockForUpdate()->first();

            if ($payout === null) {
                throw new PayoutRefused('payout_not_waiting');
            }

            // The name check is the last step before the money is sent (section 6.5).
            if (! $payout->payoutAccount->isUsable()) {
                throw new PayoutRefused('payout_name_not_checked');
            }

            // Two people recording one transfer on different advances wait for each other here.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["payout:{$payout->channel->value}:{$reference}"]);

            if (Payout::query()->where('status', PayoutStatus::Confirmed->value)->where('channel', $payout->channel->value)->where('provider_reference', $reference)->exists()) {
                throw new PayoutRefused('payout_reference_used');
            }

            try {
                $figures = $this->quoter->quote($locked, $locked->pricingTerms(), $locked->payrollTerms(), $paidOn);
            } catch (InvalidArgumentException) {
                throw new PayoutRefused('payout_date_after_repayment');
            }

            $changed = ! $figures->sameAs($this->offered($offer, $figures));
            AdvanceQuoter::fill($locked, $figures);

            $payout->status = PayoutStatus::Confirmed;
            $payout->provider_reference = $reference;
            $payout->paid_on = $paidOn;
            $payout->confirmed_by = $accountsUser->id;
            $payout->confirmed_at = now()->toImmutable();
            $payout->save();

            foreach ($figures->instalments as $instalment) {
                Instalment::query()->create([
                    'advance_id' => $locked->id,
                    'number' => $instalment->number,
                    'due_date' => $instalment->dueDate,
                    'amount_ngwee' => AdvanceQuoter::ngwee($instalment->amount),
                ]);
            }

            foreach ([
                [LedgerEntryType::PrincipalDisbursed, $figures->youReceive],
                [LedgerEntryType::ApplicationFeeCharged, $figures->applicationFee],
                [LedgerEntryType::ServiceFeeCharged, $figures->serviceFee],
                [LedgerEntryType::InterestCharged, $figures->interest],
            ] as [$type, $amount]) {
                // A rate of 0% gives a zero charge, which is not written.
                if (! $amount->isZero()) {
                    Ledger::post($locked->id, $type, $amount, $paidOn, $accountsUser->id);
                }
            }
        }, from: [AdvanceStatus::PayingOut]);

        $this->notifier->paid($moved, $changed);

        return $moved;
    }

    /**
     * The figures the borrower accepted, to compare with the figures for the payout date.
     */
    private function offered(Offer $offer, AdvanceFigures $now): AdvanceFigures
    {
        $money = static fn (int $ngwee): Money => Money::ofMinor($ngwee, 'ZMW');

        return new AdvanceFigures(
            payoutDate: $offer->payout_date,
            applicationFee: $money($offer->application_fee_ngwee),
            youReceive: $money($offer->payout_amount_ngwee),
            serviceFee: $money($offer->service_fee_ngwee),
            interest: $money($offer->interest_ngwee),
            totalRepayment: $money($offer->total_repayment_ngwee),
            monthlyRepayment: $money($offer->monthly_repayment_ngwee),
            firstRepaymentDate: $offer->first_repayment_date,
            finalRepaymentDate: $offer->final_repayment_date,
            firstPeriodDays: $now->firstPeriodDays,
            instalments: [],
        );
    }
}
